# Suivi de la chaudière

Application de suivi de la chaudière ÖkoFEN Pellematic (Touch V02.00m) : elle récupère chaque heure les journaux minute du Touch, en tire les cycles du brûleur et un bilan par jour, et tient le journal des réglages pour comparer le fonctionnement avant et après chaque changement. Elle répond à `/` et se place derrière un reverse proxy, qui peut la servir sous un préfixe (voir [Mise en production](#mise-en-production)).

## Stack

- PHP 8.5, Symfony 8.2
- Doctrine ORM + SQLite (`data/chauffage.db`)
- Twig, Translation, Symfony UX Chart.js, AssetMapper (sans Node)
- Scheduler + Messenger pour la collecte, HttpClient pour le Touch
- PHPUnit, PHPStan niveau 10

## Démarrage

L'environnement de développement est piloté par [Castor](https://castor.jolicode.com) et [castor-devtools](https://github.com/ogmdev/castor-devtools) : un conteneur FrankenPHP derrière l'ingress Traefik partagé, en HTTPS (mkcert).

```bash
./castor docker:start
./castor db:migrate
./castor dev:help
```

L'application répond sur https://app.chauffage.localhost:8443/. `./castor dev:doctor` diagnostique l'environnement. Castor charge `compose.ingress.yaml` en plus de `compose.yaml` (variable `COMPOSE_FILE` de son contexte par défaut) : ce fichier branche le conteneur sur l'ingress et retire le port publié, avec la balise `!reset` qui demande Docker Compose 2.24.4 ou plus récent. Sans Castor, voir [Development](../README.md#development) dans le README racine.

L'application vit dans `suivi/` et non à la racine du dépôt : `castor.php` décrit donc le checkout avec `Checkout::main(__DIR__)` ; les worktrees de castor-devtools ne sont pas pris en charge.

## Données

Le dossier `data/` contient la base SQLite et l'archive brute des journaux (`data/touch/`). Son contenu n'est **jamais versionné** : seul `data/.gitkeep` l'est, pour que le dossier existe dans un clone neuf.

### Importer des journaux

Un poste de développement qui n'atteint pas la chaudière importe des journaux déjà récupérés, copiés dans `data/import/` :

```bash
./castor data:import                 # dossier data/import par défaut
./castor data:import data/import/touch_20261026.csv
./castor data:import --force         # réimporte même un fichier inchangé
./castor data:recalculate            # recalcule cycles et bilans de toutes les mesures
```

L'import peut être relancé : un fichier identique est ignoré, un fichier qui a grandi (celui du jour) remplace les mesures de sa journée. Chaque import recalcule aussi la veille : un cycle ou une charge commencé avant minuit appartient à la veille, mais ne se termine que dans le journal du lendemain.

### Le journal du Touch

Le Touch écrit une ligne par minute dans un journal du jour, servi en `GET /logfiles/pelletronic/touch_AAAAMMJJ.csv` après connexion, et ne garde que 4 à 5 jours. Latin-1, séparateur `;`, virgule décimale, heure locale.

- **Écrit en différé.** Le fichier servi peut avoir plus d'une heure de retard (de 70 à 85 min observées), puis rester identique d'une collecte à l'autre avant de rattraper d'un coup. La cause n'est pas établie : écriture par paquets, ou mise à jour déclenchée par l'appli web, qui envoie sans cesse `L_lade_aufzeichnungspfad=1`. Les dernières mesures arrivent avec ce retard ; le tableau de bord l'indique sans le traiter comme une erreur.
- **Une heure qui recule.** Les lignes sont datées par l'horloge de la chaudière : quand on la remet à l'heure alors qu'elle avançait, le journal repart en arrière. Les lignes qui précèdent ce recul sont alors datées dans le futur : la lecture les écarte au profit des suivantes. Avant d'insérer, l'import efface en base toute la journée du fichier (et au-delà de minuit si ses dernières lignes en débordent), si bien que ces mesures disparaissent aussi de la base.
- **Une date qui recule d'un jour.** Une horloge recalée à la main sur l'écran juste après minuit, en passant par la date, fait écrire dans le journal du jour des lignes datées de la veille, parfois même du début de la veille. Ces lignes recouvrent celles du journal de la veille, seul à faire foi : la lecture écarte toute ligne datée avant le jour du fichier, et l'import n'efface jamais en base avant minuit de ce jour. Sans cela, une ligne datée du début de la veille étendait l'effacement à presque toute cette journée, que le collecteur ne réimportait pas, son fichier n'ayant pas changé.
- **Mesures stockées en UTC.** Le Touch passe à l'heure d'hiver : le journal du dernier dimanche d'octobre compte 25 heures, et l'heure de 2 h à 3 h y figure deux fois. Pour une heure locale ambiguë, la lecture retient le premier instant UTC postérieur à la ligne précédente. Les pages affichent l'heure de `TOUCH_TIMEZONE`.
- **Colonnes retenues** : températures (extérieure, chaudière, flamme, départs, ECS) et consignes, état du brûleur, pompes, vis, ventilateurs, dépression, aspiration, allumeur. Le CSV brut reste archivé pour le reste.
- **Phases** (`PE1 Status`) : 0 à 3 allumage, 4 combustion, 5 fin de combustion, 7 aspiration, 8 à 10 alarme, le reste arrêt.
- **Cycle** : de l'entrée en allumage, combustion ou fin de combustion depuis une autre phase, jusqu'à la sortie de ces trois phases. Une aspiration en cours de cycle ne le termine pas : la chaudière remplit sa trémie, puis reprend là où elle en était sans nouvel allumage (`3` → `7` → `4`). Ses minutes ne comptent dans aucune phase du cycle. En revanche, si la chaudière repart après l'aspiration par un nouveau démarrage (`5` → `7` → `2`), un nouveau cycle commence. Un cycle déjà commencé au début des mesures est ignoré ; il appartient au jour où il commence.
- **Démarrage** : passage de `PE1 Status` à `1` ou `2` depuis un autre statut, c'est-à-dire le lancement d'une séquence d'allumage ; la mesure de la veille sert de point de départ au premier passage du jour. Les aspirations ne comptent pas comme autre statut : une trémie remplie en plein allumage (`2` → `7` → `2`) reste un seul démarrage, comme elle reste un seul cycle. Ce n'est pas tout à fait un cycle : un redémarrage à chaud passe directement de l'arrêt à la combustion (`99` → `4`). Ce jour-là, la page journée liste un cycle de plus que le nombre de démarrages. Les démarrages comptent les allumages, ceux qui font tourner la vis et l'allumeur pour rien : c'est ce que les réglages cherchent à réduire.
- **Bilan journalier** : jour local, de minuit à minuit. Un jour de moins de 23 h de mesures est marqué incomplet et ne compte pas dans les comparaisons.

### Vis et degrés-jours

Une chaudière à granulés peut faire une vingtaine de cycles courts par jour en mi-saison, et un quart à un tiers de la vis tourner pendant l'allumage. Pour juger un réglage, on suit le temps de marche de la vis, qui reflète les granulés brûlés, et on le rapporte au froid du jour.

- **Vis** : pour chaque minute, `60 × marche / (marche + pause)` secondes, avec `PE1 Einschublaufzeit[zs]` (`auger`) et `PE1 Pausenzeit[zs]` (`auger_pause`), les durées de marche et de pause de la vis à ce moment-là. Une minute sans aucune des deux ne compte pas. La somme du jour est ventilée par phase : allumage (statuts `0` à `3`), combustion (`4`) et fin de combustion (`5`). Le total comprend aussi les autres statuts : en pratique, la vis ne tourne qu'en allumage et en combustion.
- **Indicateurs dérivés** : part de l'allumage dans la vis, vis d'allumage et de combustion par démarrage.
- **Degrés-heures** : pour chaque minute mesurée, `max(0, 18 − AT) / 60`, avec la température brute de la sonde extérieure. Une minute sans valeur de la sonde compte pour l'écart moyen des minutes qui en ont une : sinon, une panne de sonde ferait baisser les degrés-jours sans toucher à la vis, et la vis par degré-jour monterait sans raison. Un jour sans aucune valeur n'a pas de degrés-jours. Les degrés-jours affichés valent les degrés-heures divisés par 24. La base de 18 °C est celle des degrés-jours de chauffage usuels. Elle reste au-dessus des limites de chauffe usuelles, si bien que tout jour où les circuits peuvent chauffer compte des degrés-heures. Surtout, elle ne dépend d'aucun réglage de la chaudière : une base calée sur la limite de chauffe changerait avec le réglage même qu'on juge. Un décalage constant de la sonde extérieure ne gêne pas une comparaison avant/après. En revanche, il empêche de comparer ces degrés-jours à ceux de Météo-France : une sonde qui lit 2 °C trop chaud compte jusqu'à 2 DJ de moins par jour, tout l'écart les jours qui restent sous 18 °C.
- **Vis par degré-jour** : la vis du jour divisée par ses degrés-jours. Elle n'est pas calculée sous 1 degré-jour (`Day::MINIMUM_DEGREE_DAYS`), où le rapport ne veut plus rien dire.
- **Démarrages par heure de pompes** : les démarrages du jour divisés par les heures où une pompe de circuit tourne. Proche de 1, il dit que le brûleur repart environ toutes les heures, que la demande soit faible ou plus forte. Il dit si un réglage retire des démarrages à chaleur égale ou seulement des heures de pompes. Il n'est pas calculé sous 60 minutes de pompes (`Day::MINIMUM_PUMP_MINUTES`), où le rapport ne veut plus rien dire. Il compte aussi les démarrages dus à l'eau chaude.
- **Limites** :
  - le temps de vis est un indicateur **relatif** de la consommation, pas des kilos : le débit de la vis varie avec la granulométrie et le remplissage de la trémie ;
  - la vis comprend l'eau chaude sanitaire et les pertes de la chaudière, qui ne dépendent pas du froid. La vis par degré-jour n'est donc pas constante d'un jour à l'autre : sur quatre jours de mi-saison, elle a presque doublé entre le plus froid et le plus doux. Elle corrige grossièrement de la météo. Le nuage « vis selon les degrés-jours », avant et depuis le dernier réglage, montre mieux l'effet d'un changement à froid égal ;
  - le journal porte la valeur instantanée des durées de marche et de pause, à la minute : un changement de cadence en cours de minute n'est pas vu.
- **Étalonnage** : `PELLET_GRAMS_PER_AUGER_SECOND` convertit les secondes de vis en grammes pour le stock du silo (voir [Livraisons de granulés](#livraisons-de-granulés)). Les sommes de vis stockées ne changent pas avec lui.
- **Vérification** : sur les journaux du 25 au 28/10/2026, le calcul retrouve à la seconde près les valeurs d'un script indépendant (démarrages 18, 23, 13 et 16 ; vis 4 448, 4 813, 3 497 et 4 031 s). `tests/Analysis/touch_20261027_excerpt.csv`, un extrait de 19:00 à 22:29 du 27/10, sert de cas de test.
- Ces valeurs sont calculées à l'import. Les jours importés avant leur ajout restent à zéro jusqu'à `./castor data:recalculate` (en production : `php bin/console app:recalculate` dans le conteneur du worker).

### Circuits de chauffage

Un circuit dont la consigne de départ reste collée au départ minimum chauffe trop sans que la pente, le pied ou l'ambiance n'y changent rien. Ces calculs le montrent à chaque recalcul de jour, sur les minutes du journal.

- **Régulation, par circuit et par jour** (`Analysis\Circuits`) : sur les minutes où la pompe du circuit tourne, consigne et départ moyens, écart moyen départ − consigne et part des minutes à 1 K près (`Circuits::ON_TARGET_DEVIATION`). L'écart moyen dit si la vanne tient la consigne ; la part à 1 K près, si elle oscille.
- **Consigne collée à une borne** : part des minutes de pompe où la consigne de départ vaut le départ minimum ou maximum réglé, à 0,05 K près, rapportée aux seules minutes dont les bornes sont connues (`boundedMinutes`). La borne est celle du dernier relevé horaire avant la minute (`Analysis\FlowLimits`), pas celle d'aujourd'hui : après un changement du départ minimum, les jours d'avant restent jugés avec l'ancienne valeur. Sans relevé avant la minute, la colonne reste vide plutôt que de deviner. Au-delà de 90 % au minimum, la case passe en rouge : la courbe ne décide plus rien.
- **Courbe de chauffe** (`Monitoring\HeatingCurve`) : `départ = pied + pente × (15 − T ext) + (T ambiance − 20) × (1 + pente)`, bornée par le départ minimum et maximum, avec les réglages du dernier relevé. Juste après un réglage, tant que le journal (2 h de retard) n'a pas de mesure postérieure, la page le dit au lieu de comparer. La formule a été déduite d'un point mesuré ; la page la confronte à chaque minute de pompe depuis le dernier réglage du circuit (7 jours au plus) et donne l'écart médian. Sur dix jours de journaux d'une V02.00m, elle retrouve la consigne d'un circuit à radiateurs à 0,02 K près (3 891 minutes) et celle d'un plancher à 0,00 K (4 287 minutes, toutes au minimum). Un écart de plus d'un degré dirait que la régulation lisse la température extérieure ou que la formule est fausse. Les points du graphique sont des moyennes horaires, pour rester lisibles sur une semaine.
- **Plages horaires** (`Analysis\TimeSlots`) : le programme horaire ne se lit pas par l'interface du Touch (HTTP 500 sur `zeitprogramm`), mais le journal porte les consignes qu'il applique : `HK1 RT Soll`, `HK2 RT Soll` et `WW1 Soll`. Une plage est une suite de minutes où la consigne dépasse d'au moins un demi-degré la plus basse du jour. Pour les circuits, elle est coupée à chaque changement de palier : confort, réduit et hors gel donnent trois paliers distincts. Pour le ballon, elle reste entière : une fois le ballon chargé, `WW1 Soll` baisse de l'hystérésis (48 → 38 °C) jusqu'à la fin de la plage, à une heure qui dépend de l'eau tirée et non du programme. La page « Programmes » compare chaque jour complet au même jour de la semaine précédente, sur les heures seulement : les plages de confort (le palier le plus haut) pour les circuits, toutes les plages pour le ballon. Le réduit et le hors gel sont écartés : le hors gel remplace le réduit quand la température extérieure dépasse la limite de chauffe réduite, si bien que deux nuits au même programme diffèrent par la météo. Les consignes ne sont pas comparées non plus : un changement de consigne est un réglage relevé, déjà au journal des réglages. La bascule varie de quelques minutes d'un jour à l'autre, d'où une tolérance de 10 minutes (`SchedulesController::TOLERANCE_MINUTES`) ; une fin de plage à minuit compte pour 24:00. Le début d'une plage de circuit qui tombe pendant une plage du ballon du même jour, les deux semaines, n'est pas comparé : avec la priorité ECS, les circuits restent coupés jusqu'à la fin de la charge, qui varie avec l'eau tirée. La fin de la plage reste comparée, et un début dans la plage du ballon une semaine seulement aussi : il signale un vrai décalage. Un mode forcé ou une coupure se signale de la même façon : seul le journal des réglages dit lequel.
- **Trous de mesures** (`Analysis\Gaps`) : au moins 5 minutes sans ligne entre deux mesures, bornées au jour et comptées en minutes entières. Les mesures qui encadrent le jour sont cherchées dans toute la base, pas seulement dans la marge de 3 h du recalcul : une coupure de 20:00 à 5:00 apparaît sur les deux jours. Un trou en fin de journée n'apparaît qu'une fois la mesure suivante importée : sinon, la journée en cours aurait toujours un trou. L'import recalcule donc depuis le jour de la dernière mesure qui précède le journal, et non la seule veille : après plusieurs jours sans journal, le dernier jour mesuré reçoit son trou de fin. Un jour sans aucune mesure n'a pas de ligne : le tableau de bord le cite à part, « aucune mesure le … ». Une chaudière coupée, pour un ramonage par exemple, ne se voyait sinon qu'en lisant les journaux.
- **Démarrages par cycle** : un cycle compte les démarrages qui y tombent ; vide (« — ») tant que le cycle n'a pas été recalculé, pour ne pas le confondre avec un redémarrage à chaud. Plus d'un, c'est un allumage raté puis relancé sans arrêt complet. Zéro, c'est un redémarrage à chaud.
- **Dépression** : moyenne de `PE1 Unterdruck Ist` et de sa consigne sur les minutes de combustion, par cycle et par jour. Un écart durable à la consigne est à montrer au technicien.
- Comme les autres valeurs du jour, elles sont calculées à l'import : les jours importés avant leur ajout affichent « pas encore recalculé » jusqu'à `app:recalculate`.

### Eau chaude sanitaire

Avec un programme horaire, le ballon n'est réchauffé que pendant ses plages : hors plage, sa consigne tombe très bas. On veut savoir si ses charges tombent pendant les cycles de chauffage ou ajoutent des démarrages, et ce que devient le ballon entre deux plages.

Une sonde placée au tiers bas du ballon voit la zone où entre l'eau froide aux puisages, la plus froide : 65 °C à sa hauteur garantissent tout le volume au-dessus. Elle chute donc de 20 à 27 K en 3 à 4 h après chaque charge, puis se stabilise vers 35 °C, alors que l'eau tirée en haut reste plus chaude : ce n'est ni une panne ni une perte du ballon.

- **Colonnes** : `WW1 EinT Ist` (température du ballon au tiers bas, `dhw`), `WW1 Soll` (sa consigne, `dhw_setpoint`) et `WW1 Pumpe` (pompe de charge du ballon, `dhw_pump`).
  - `WW1 AusT Ist` n'est pas retenue : sur les journaux de référence, elle vaut `WW1 EinT Ist` à chaque minute. Les deux colonnes viennent sans doute d'une seule sonde.
  - `Zubrp1 Pumpe` (`pompe_charge`) est la pompe d'alimentation et n'entre pas dans le calcul.
  - Les deux pompes restent à zéro sur tous les journaux de référence, qui ne contiennent aucune charge (mode vacances, consigne à 10 °C).
- **Charge** : une suite de minutes pendant lesquelles `WW1 Pumpe` tourne. Une pause de la pompe pendant laquelle le ballon reste sous sa consigne ne coupe pas la charge : la pompe attend que la chaudière remonte, la demande n'est pas satisfaite. La charge se termine à la dernière minute de pompe avant que le ballon rejoigne sa consigne ; un démarrage pendant une pause ne lui est attribué que si la pompe reprend ensuite. Mêmes conventions que pour les cycles : une charge déjà commencée au début des mesures est ignorée ; elle appartient au jour où la pompe démarre ; si elle est encore en cours à la fin des mesures, elle s'arrête à la dernière, puis l'import suivant la recalcule, celui du lendemain compris. Un trou de plus de 2 minutes dans les mesures coupe la charge : on ne sait pas ce que la pompe a fait pendant ce temps. Pour chaque charge sont stockés : la demande, les minutes de pompe (pauses exclues), le ballon au début et à la fin, la chaudière au début et son minimum pendant la charge.
- **Demande** : la pompe ne démarre sans doute qu'une fois la chaudière assez chaude, si bien qu'un démarrage lancé par l'eau chaude peut la précéder de plusieurs minutes. La charge remonte donc aux minutes qui précèdent la pompe pendant lesquelles le ballon est sous sa consigne (`dhw < dhw_setpoint`), sans dépasser 30 minutes (`DhwChargeDetector::MAX_DEMAND_MINUTES`) : au-delà, un démarrage relève plus du chauffage que de l'eau chaude. Sans ballon sous sa consigne juste avant la pompe, la demande commence avec la pompe.
- **Lien avec les cycles** : c'est la question principale. On relève la phase du brûleur au début de la demande ; une aspiration y reprend le statut qui la précède. Une charge se voit attribuer chaque démarrage (même définition que plus haut) survenu entre le début de la demande et la fin de la pompe. Un brûleur déjà en allumage au début de la demande a été lancé par autre chose : ce démarrage ne compte pas.

  La charge est alors marquée « démarrage provoqué ». Sans démarrage, elle est marquée « pendant un cycle » si le brûleur était en allumage, en combustion ou en fin de combustion, et « sans brûleur » sinon : la chaleur de la chaudière a suffi.
- **Par jour** : nombre de charges, minutes de pompe (`dhwPumpMinutes`, déjà compté), ballon minimum et maximum sur toutes les minutes du jour, démarrages dus à l'eau chaude. Ces derniers sont les démarrages du jour qui tombent dans une charge, demande comprise, y compris celle d'une charge du lendemain : ils ne dépassent jamais les démarrages du jour. Le minimum du ballon est celui du tiers bas : il ne dit pas ce qui reste d'eau chaude en haut. Charges et démarrages dus à l'eau chaude restent vides (« — ») tant que le jour n'a pas été recalculé : l'avant/après les écarte au lieu de les compter à zéro.
- **Légionelles** : les jours où le ballon atteint la cible `LEGIONELLA_TEMPERATURE`, 65 °C par défaut, et sur la page « Eau chaude » la date de la dernière montée, signalée au-delà d'une semaine. Le jour du cycle n'est pas figé : `legionellen_wochentag` est relevé mais son codage n'est pas connu, et ce qui compte est une montée par semaine, quel qu'en soit le jour.
- **Montée hebdomadaire** (`Monitoring\LegionellaRise`) : le dernier jour où le ballon dépasse 60 °C (ou la cible, si elle est plus basse), son maximum, l'heure où il atteint la cible et la marge jusqu'à la fin de la plage, ou, faute d'y arriver, le temps qui manquait au rythme de la dernière demi-heure. La plage retenue est la dernière commencée avant le maximum : le ballon continue de monter quelques minutes après la fin de plage, chaudière encore chaude. La note donne aussi les minutes passées à 60 °C ou plus, en comptant les mesures de la journée : la règle française pour les ballons de 400 L et plus (arrêté du 30/11/2005) tient une heure à 60 °C pour équivalente à quelques minutes à 65 °C ; pour un ballon plus petit, c'est un repère.
- **Réglages relevés** : en plus de `ww[0].temp_heizen`, `temp_absenken` et `hysterese`, la collecte relève `ww[0].betriebsart[1]`, `ww[0].ueberhoehung`, `ww[0].legionellen_wochentag` et `hk[0|1].betriebsart[1]`. Le contenu des programmes horaires (`zeitprogramm`) n'est pas lisible par l'interface : les plages se reconstituent à partir des consignes du journal (voir « Circuits de chauffage ») et la page « Programmes » signale un changement d'une semaine à l'autre ; le journal des réglages en garde la raison.
- **Limites** :
  - la règle n'est confrontée qu'à une seule vraie charge, celle du 30/10/2026 ;
  - un démarrage pendant la charge ou sa demande lui est attribué, même s'il aurait eu lieu un peu plus tard pour le chauffage. Avec un ballon tenu juste sous sa consigne (dans l'hystérésis), la demande peut couvrir jusqu'à 30 minutes de chauffage ordinaire. Avec la priorité ECS, les circuits sont coupés pendant la charge : c'est bien elle qui refroidit la chaudière. À l'inverse, un démarrage qui suit la fin de la charge, parce qu'elle a refroidi la chaudière, ne lui est pas attribué. Le nombre de démarrages par jour, avant et après un changement de plage, reste le juge final ;
  - la sonde est au tiers bas du ballon : ses températures se comparent d'un jour à l'autre, pas à l'eau tirée au robinet, prise en haut.
- **Tests** : `TestFixtures::sundayWithLegionellaRise()` et `tuesdayWithDhwStart()` génèrent deux journées. Le dimanche, une charge tombe pendant un cycle de chauffage et monte le ballon à 65,2 °C ; le mardi, une charge démarre brûleur arrêté et provoque un démarrage. `fridayOctoberThirtieth()` reprend la charge du 30/10/2026 avec ses deux pauses de pompe. `RecalculationTest` importe aussi une charge à cheval sur minuit en deux journaux, et `DhwChargeDetectorTest` couvre la demande avant la pompe, les pauses et les trous de mesures.
- **Journal du 30/10/2026**, première vraie charge observée :
  - `WW1 Pumpe` tourne pendant la plage : c'est bien elle qui charge le ballon.
  - La consigne passe de 10 à 55 °C à 4:22 et la pompe démarre la même minute. Le ballon monte de 29,7 à 56,5 °C en 92 minutes de pompe, jusqu'à 6:03.
  - La pompe s'arrête deux fois, de 4:30 à 4:35 et de 4:40 à 4:43, quand la chaudière tombe vers 59–60 °C. Elle attend que la chaudière remonte, le ballon restant à 35 °C. Avant que ces pauses soient regroupées, la page montrait trois charges au lieu d'une.
  - Une fois le ballon à 55 °C, la consigne affichée tombe à 50 °C : `WW1 Soll` donne le seuil de la prochaine demande, hystérésis comprise, ce qui justifie la règle « ballon sous sa consigne ».
  - Le brûleur est déjà en allumage à 4:22. La chaudière démarrait alors toutes les 56 minutes environ, à chaque fois qu'elle redescendait à 72 °C, et le démarrage suivant tombait vers 4:15–4:20 : la charge est marquée « pendant un cycle ». Elle n'a ajouté aucun démarrage, puisque le brûleur tourne sans interruption jusqu'à sa fin.
  - `TestFixtures::fridayOctoberThirtieth()` reproduit ce profil.
- Ces valeurs sont calculées à l'import. Les jours importés avant leur ajout n'ont ni charge ni température du ballon (« — ») jusqu'à `./castor data:recalculate` (en production : `php bin/console app:recalculate` dans le conteneur du worker).

### Livraisons de granulés

Les livraisons donnent ce que le temps de vis ne dit pas : des kilos et des euros. Le niveau du silo que lit la chaudière ne peut pas les remplacer : `L_fuellstand_aktuell` ne bouge pas alors qu'elle brûle.

- **Saisie** : date, masse, prix à la tonne, frais et reste estimé dans le silo avant la livraison (0 s'il était vide, vide s'il est inconnu). Le coût n'est pas stocké : il vaut la masse multipliée par le prix, plus les frais. Les prix sont des centimes entiers, pour que les sommes tombent juste. Ajouter, modifier ou supprimer une livraison demande un compte administrateur (voir [Comptes](#comptes)) : un compte en lecture voit le formulaire sans pouvoir l'enregistrer.
- **Doublons** : un index unique porte sur la date, la masse, le prix et les frais. Un double clic ne crée donc pas deux lignes, même si les deux requêtes arrivent en même temps : la seconde reçoit un message. C'est la base qui tranche, car une vérification préalable laisserait passer deux requêtes simultanées.
- **Période** : d'une livraison dont le reste est connu à la suivante dont le reste est connu. Sa consommation vaut le reste au début, plus ce qui est livré, moins le reste à la fin. Les livraisons sans reste connu entre les deux comptent dans la masse livrée sans couper la période.
- **Même jour** : les livraisons d'un même jour comptent pour une seule, avec la somme des masses et des coûts. Leur reste est le plus petit de ceux indiqués : une livraison ne peut que faire monter le niveau, donc le plus petit est le plus proche du silo avant la première, quel que soit l'ordre de saisie.
- **Reste incohérent** : un reste surestimé peut donner une consommation négative. La période l'affiche « reste incohérent » et la page le signale, sans en tirer de moyenne. Elle compte tout de même dans l'ensemble, où l'erreur d'un reste se compense entre les deux périodes qu'il sépare.
- **Maximum** : après le dernier reste connu, la période s'arrête au dernier jour de livraison, dont la masse ne compte pas puisqu'elle n'est pas brûlée. Le silo n'était peut-être pas vide à cette date : la consommation est affichée « au plus ».
- **Pas d'intervalle de livraison à livraison** : diviser une livraison par le temps jusqu'à la suivante suppose le même reste à chacune. Sur dix ans de livraisons, ce calcul a varié presque du simple au double, un écart qui tenait surtout au reste dans le silo. Seuls les restes connus bornent donc les périodes.
- **Dépensé** : le coût des livraisons de la période, pas celui des granulés brûlés.
- **Suppression** : la page de modification y mène, après une page de confirmation qui fonctionne sans JavaScript. Elle est définitive.
- **Stock dans le silo** (`Monitoring\PelletStock`) : il part du dernier reste connu, celui d'un contrôle du silo ou d'une livraison dont le reste est noté, les livraisons d'un même jour comptant pour une (`DailyDeliveries`), ajoute les livraisons suivantes et retire la vis brûlée depuis, jour par jour, au débit de `PELLET_GRAMS_PER_AUGER_SECOND` en grammes par seconde de vis. Le `.env` fournit 1.0, une valeur arbitraire à étalonner : le débit dépend de la vis et de la granulométrie. Deux contrôles du silo espacés, ou une charge d'eau chaude dont on connaît l'énergie, le donnent. Il reste donné à ±30 % (`PelletStock::UNCERTAINTY`), d'où la fourchette. Le jour du contrôle ne compte pas : le reste noté le soir l'inclut déjà. Un jour sans mesure compte au rythme récent, mais au-delà de 7 jours sans mesure (`PelletStock::MAX_DAYS_WITHOUT_MEASUREMENT`) le stock redevient inconnu plutôt que d'inventer. Si la dernière livraison n'a pas de reste noté, le stock reste inconnu jusqu'au premier contrôle.
- **Contrôle du silo** (`/deliveries/silo`) : une date et le reste estimé, à vue ou par pesée, sans livraison. Une entité à part plutôt qu'une livraison de 0 kg, qui fausserait le prix au kilo et les périodes de consommation. Deux contrôles espacés diront aussi le vrai débit de la vis.
- **Date de commande** : le bas de la fourchette divisé par le plus fort du rythme des 14 derniers jours complets et de la moyenne annuelle des livraisons, moins le délai de livraison `DELIVERY_LEAD_DAYS`, 21 jours par défaut. Le plus fort des deux, parce que le rythme de novembre sous-estime l'hiver et la moyenne annuelle l'été. Elle reste prudente sans prévoir le froid : un hiver rude l'avance.

## Collecte

En production, le worker exécute chaque heure, à la 7ᵉ minute, la collecte, qui :

1. télécharge les journaux des 5 derniers jours et importe ceux qui ont changé ;
2. relève une quinzaine de compteurs (état, températures, démarrages, allumages, heures, silo, défauts) et une trentaine de réglages (limites de chauffe, courbes, ambiances, départs, ECS, consigne et arrêt de la chaudière).

Un relevé enregistre, pour chaque variable, sa valeur, son unité et son nombre de décimales (`Touch\ReadValue`) : le libellé et le texte affiché se calculent à l'affichage. Un réglage dont la valeur change d'un relevé à l'autre entre au journal des réglages, daté du relevé : une modification faite sur la chaudière apparaît donc dans l'heure.

- **Lecture seule** : la collecte ne fait que se connecter (`POST /index.cgi`), lire (`POST /?action=get&attr=1`) et télécharger (`GET /logfiles/…`). Elle n'envoie jamais `action=set`, pas même le rafraîchissement de la liste des journaux que fait l'appli web : les noms se déduisent de la date.
- **Directement sur le LAN** (`TOUCH_URL`), sans passer par un reverse proxy.
- **Une session réutilisée** : comme l'interface web, la collecte se connecte une fois puis garde sa session, au lieu de se reconnecter à chaque requête. Le cookie `pksession` est gardé dans le cache `cache.app`, qui survit aux requêtes, alors que FrankenPHP sans mode worker repart de zéro à chacune. Chaque conteneur a son propre cache : l'application web et le worker tiennent une session chacun. Un refus (403 ou redirection vers la page de connexion) déclenche une seule reconnexion ; une réponse illisible ou sans aucune valeur efface aussi la session, et échoue.
- **Des libellés propres à l'application** : le Touch renvoie un libellé vide ou `???` pour certaines variables (heures de brûleur, compteur de défauts) et des abréviations pour les autres. `Touch\TouchLabels` nomme celles que la collecte relève, avec les textes du catalogue (`touch.variable.*`, précédés de l'organe `touch.component.*`) ; toute autre garde le nom de sa variable. Le journal des réglages garde le libellé du jour de la détection.
- **Un contrôle de l'horloge** : le relevé lit aussi l'heure de la chaudière (`L_fernwartung_datum_zeit_sek`, l'heure locale en secondes comptées comme de l'UTC) et la compare à celle du serveur. `app:collect` affiche l'écart, le worker le journalise et le tableau de bord le signale au-delà de 5 minutes (`BoilerClock::CONTROLLER_THRESHOLD_SECONDS`) : les plannings de chauffage et la datation des mesures sont alors décalés d'autant. L'écart entre la dernière mesure et le relevé, lui, n'est pas un contrôle d'horloge : c'est le retard d'écriture du journal.
- **Aucune mise à l'heure par l'application.** En V02.00m, la mise à l'heure par l'interface web décale l'horloge de plusieurs heures au lieu de la régler, et le décalage n'est pas constant. Pour régler l'horloge, passer par l'écran de la chaudière, puis vérifier l'écart affiché par `app:collect` avant de retoucher quoi que ce soit.
- **Un verrou** (`symfony/lock`) empêche une collecte manuelle et celle du worker d'interroger le Touch en même temps.

Pour lancer une collecte tout de suite (depuis un hôte qui atteint la chaudière) : `php bin/console app:collect`.

## Home Assistant

Le Touch V02.00m n'a ni l'interface JSON ni le Modbus TCP qu'utilisent les intégrations Home Assistant pour ÖkoFEN : ils n'arrivent qu'en 2.09b. L'application publie donc elle-même l'état de la chaudière sur un broker MQTT, avec la découverte automatique de Home Assistant : l'appareil « Chaudière » et ses entités apparaissent sans configuration.

- **Toutes les minutes**, le worker lit l'état, les températures, les compteurs et l'horloge en une requête (`LiveReading::readWaitingForTheLock()`, sous le même verrou que la collecte), puis publie deux messages retenus :

  | Topic | Contenu |
  |---|---|
  | `homeassistant/device/okofen_boiler/config` | découverte : appareil, origine et entités (`HomeAssistantBoiler::entities()`) |
  | `heating/state` | un JSON avec toutes les valeurs et l'heure du relevé |
  | `heating/settings` | un JSON avec les réglages lus par la dernière collecte horaire |

- **Réglages toutes les heures** : la collecte horaire lit déjà les 41 réglages (`TouchVariables::SETTINGS`) pour détecter les changements ; elle les publie ensuite sur `heating/settings`, sans requête de plus au Touch. Ce sont des entités de diagnostic (`HomeAssistantBoiler::settings()`), dont l'historique montre quand un réglage a changé. Températures en °C, écarts (surélévation, hystérésis) en K sans classe de température, que Home Assistant convertirait comme des températures absolues, durées en minutes ; modes et programmes en texte. Aucune n'a de `state_class` : un réglage n'a pas besoin de statistiques à long terme. Leurs identifiants dérivent du nom de la variable (`setting_local_hk_0_heizkurve_steigung`) et ne changent donc pas avec un libellé.

- **Lecture seule par construction** : aucune entité n'a de topic de commande et l'application ne s'abonne à rien. Home Assistant ne peut rien envoyer à la chaudière, même mal configuré.
- **Valeurs qui expirent** : chaque mesure porte `expire_after` à 300 s, chaque réglage à 3 h, ce qui tolère une collecte horaire sautée. Si le worker s'arrête, Home Assistant affiche « indisponible » plutôt qu'une valeur figée. Une lecture en échec publie `reachable` à `OFF` et les mesures à `null`, que Home Assistant affiche comme inconnues.
- **Alertes prêtes** : `fault` (au moins un défaut en mémoire), `clock_drifted` (au-delà de `BoilerClock::CONTROLLER_THRESHOLD_SECONDS`) et `reachable` sont des capteurs binaires.
- **Valeurs écartées** : les heures de brûleur (compteur qui ne couvre qu'une partie de la vie de la chaudière) et le silo calculé (figé). Les démarrages du jour se calculent dans Home Assistant à partir du compteur publié. La phase du cycle, que l'application tire du journal, arrive avec le retard d'écriture de celui-ci (une à deux heures) : l'état publié chaque minute la remplace. Les granulés brûlés attendent un premier contrôle du silo, sans lequel le stock reste inconnu.
- **Découverte republiée à chaque passage** : un redémarrage de Home Assistant est couvert sans abonnement à `homeassistant/status`, donc sans processus MQTT permanent. Connexion courte (connecter, publier, déconnecter) avec `php-mqtt/client`, en MQTT 3.1.1, QoS 0.
- **Désactivée tant que `MQTT_DSN` est vide** : le worker ne lit alors pas la chaudière chaque minute. Un broker injoignable n'interrompt pas le worker : l'échec est journalisé en avertissement.
- **Réseau** : le worker doit atteindre le broker de `MQTT_DSN`, par exemple par un réseau Docker partagé avec lui et son nom de service. Il s'y présente sous l'identifiant de client `pellet-boiler-monitor`, qui est aussi l'origine annoncée à Home Assistant.
- **Circuits nommés par leur numéro** : « Départ circuit 1 », « Départ circuit 2 », quel que soit leur émetteur. Un nom propre à l'installation se donne dans Home Assistant, qui le garde d'une découverte à l'autre.
- **Pas d'imitation de l'API JSON d'ÖkoFEN** pour réutiliser l'intégration HACS : son format n'est pas documenté, les noms des variables diffèrent en 2.00m, et elle afficherait des commandes qui ne marcheraient pas.

## Écrans

- **Tableau de bord** (`/`) : alertes (aucune mesure depuis plus de 4 h, trous de mesures des 7 derniers jours, horloge décalée), dernier relevé (état, températures, stock de granulés estimé, démarrages, défauts), température extérieure par jour (moyenne dans la bande du minimum au maximum), temps passé par jour en allumage, combustion et fin de combustion, vis par jour et par phase, vis selon les degrés-jours (avant et depuis le dernier réglage), courbes des démarrages par jour et de la combustion par démarrage, démarrages selon la température extérieure (avant et depuis le dernier réglage), tableau des 30 derniers jours avec le nombre de réglages de chaque jour, derniers réglages. Sur les courbes, un point creux marque un jour incomplet et un « • » après la date, un jour de réglage. Le « silo calculé » du Touch a laissé sa place au stock estimé : il ne bouge pas.
- **Maintenant** (`/live`) : les compteurs du relevé lus sur la chaudière au moment de l'affichage, avec l'heure de la régulation, que la page rafraîchit elle-même toutes les 60 s (`LiveReading::REFRESH_SECONDS`). Un rafraîchissement qui échoue, réponse en erreur ou réseau coupé, est signalé au-dessus des valeurs, qui restent celles de la dernière lecture réussie. Une lecture de moins de 30 s (`LiveReading::CACHE_SECONDS`) est réutilisée, pour que plusieurs onglets ou visiteurs ne multiplient pas les requêtes au Touch, qui répond lentement. Un échec est retenu 60 s (`LiveReading::SECONDS_AFTER_FAILURE`) : une chaudière muette ne bloque qu'un affichage par minute. Chaque requête de la lecture est limitée à 12 s, si bien que les quatre requêtes du pire cas restent sous les 60 s du `proxy_read_timeout` par défaut de nginx. La lecture prend le même verrou que la collecte, sans l'attendre : si le verrou est pris par la collecte ou une autre lecture, la page s'affiche aussitôt avec le dernier relevé enregistré, sans retenir d'échec. Le cache passe par PSR-6 et non par `CacheInterface::get()`, dont la protection contre les accès simultanés ferait attendre les autres onglets. Dès que la lecture directe manque, la page montre le dernier relevé enregistré en le disant, limité aux compteurs : il contient aussi les réglages, que cette page n'affiche pas. C'est l'écran d'accueil du Touch refait côté suivi, première étape d'une interface qui remplacerait l'appli web ÖkoFEN ; elle ne fait que lire.
- **Journée** (`/day/AAAA-MM-JJ`) : vis du jour (totale, à l'allumage, par démarrage, par degré-jour) et degrés-jours, températures de chaudière et des départs à la minute, frise de l'état du brûleur, température extérieure à la minute, liste des cycles avec leurs démarrages et leur dépression, trous de mesures, réglages du jour, dépression moyenne en combustion. Section « Eau chaude » : bilan du jour, températures du ballon, de sa consigne (en pointillés) et de la chaudière à la minute, liste des charges avec leur lien aux cycles.
- **Circuits** (`/circuits`) : pour chaque circuit, les réglages de la courbe, la courbe tracée en confort et en réduit avec les consignes demandées par heure, l'écart médian à la formule, et par jour les minutes de pompe, consigne et départ moyens, écart, part à 1 K près, part au minimum et au maximum.
- **Programmes** (`/schedules`) : plages des deux circuits et du ballon reconstituées sur les 14 derniers jours, avec « changé » quand elles diffèrent de la semaine précédente.
- **Eau chaude** (`/dhw`) : bilan de l'eau chaude des 30 derniers jours (charges, pompe, ballon minimum et maximum, démarrages dus à l'eau chaude, jours à 65 °C, date de la dernière montée à 65 °C, détail de la dernière montée hebdomadaire). Chaque jour renvoie à la section « Eau chaude » de sa journée. C'est une page à part, et non le tableau de bord, parce qu'elle ne sert qu'à juger le programme horaire du ballon, alors que le tableau de bord suit la chaudière. La courbe du ballon reste sur la journée, où se lisent les charges à la minute près.
- **Livraisons** (`/deliveries`) : quantités livrées, dépense, consommation moyenne, consommation par période, prix à la tonne par livraison et liste des livraisons, modifiables, puis stock estimé, date de commande et contrôles du silo. Saisie dans `/deliveries/new` et `/deliveries/silo`.
- **Réglages** (`/settings`) : journal des réglages, détectés ou saisis. La saisie manuelle sert à ce que la collecte ne voit pas : intervention du technicien, granulés, ramonage…
- **Avant et après** (`/settings/{id}/{days}`) : moyennes des jours complets qui précèdent et qui suivent le jour du changement, lui-même exclu, sur 3, 7, 14 ou 30 jours. Elle porte aussi sur l'eau chaude : charges, minutes de pompe et démarrages dus à l'eau chaude par jour. Les démarrages par heure de pompes et, pour la vis, les rapports (part de l'allumage, vis par démarrage, vis par degré-jour) se calculent sur les totaux de la période et non comme une moyenne des rapports de chaque jour : un jour doux, à peine un degré-jour, pèserait sinon autant que toute une semaine froide. La vis par degré-jour ne porte que sur les jours qui ont des degrés-jours, et elle n'est pas donnée si ces jours en comptent en moyenne moins d'un par jour.
- **Menu local** : un template `templates/local/nav.html.twig`, s'il existe, ajoute ses liens au menu, avant « Réglages ». Il reçoit `route`, le nom de la route courante, pour marquer le lien actif.

Aucune URL de l'application ne porte de query string : un reverse proxy peut donc n'en laisser passer aucune vers elle.

### Graphiques

- **Un seul axe vertical par graphique.** La température extérieure a son propre graphique, aligné sur les mêmes jours ou les mêmes minutes que ceux qu'elle explique, plutôt qu'un second axe : deux échelles sur un même graphique suggèrent des croisements qui ne veulent rien dire.
- **Des couleurs nommées, pas des valeurs.** `Charts` et `Phase::color()` donnent le nom d'une propriété CSS (`--series-1`, `--outdoor`, `--phase-combustion`…), définie dans `app.css` pour chaque thème ; un test vérifie que chaque nom émis existe dans le thème clair et dans les deux variantes du sombre. Les gris aussi sont nommés : texte et grille des axes, interstices entre barres, anneau des points. `assets/charts.js` parcourt toute la configuration à la recherche de ces noms, la remplace par sa valeur juste avant que Chart.js ne dessine (`chartjs:pre-connect`) et recommence à chaque changement de thème. Il ne touche pas à `Chart.defaults` : Chart.js recopie les réglages par défaut des axes dans chaque graphique à sa création, les changer ensuite ne recolorerait plus rien.
- **Un jour par graduation, même sans mesure.** Les graphiques par jour portent tous les jours entre le premier et le dernier jour connus ; un jour sans mesure, ou sans démarrage pour la combustion par démarrage, laisse un trou dans la courbe au lieu d'une ligne droite qui relierait deux jours éloignés comme s'ils se suivaient.

### Thème

Le sélecteur de l'en-tête propose trois modes : automatique (celui du système), clair et sombre. Le choix est gardé dans un cookie `theme` (`light` ou `dark`, absent en automatique), limité au chemin de l'application et en `SameSite=Lax` pour être envoyé aussi quand on arrive d'un lien externe (Home Assistant, un courriel), que Twig lit pour poser `data-theme` sur `<html>` dès le rendu : la page s'affiche directement dans le bon thème, sans script en ligne ni clignotement au chargement. Toute autre valeur du cookie vaut automatique. Les trois modes sont de vrais boutons radio, cachés derrière leurs icônes : les flèches du clavier et les lecteurs d'écran les traitent comme un choix unique sans script supplémentaire.

### Textes

Les textes des écrans sont dans `translations/messages+intl-icu.fr.xlf`, un message au [format ICU](https://symfony.com/doc/current/reference/formats/message_format.html) par clé. Les templates et le code ne portent que la clé : `{{ 'dashboard.title'|trans }}` dans Twig, `t('flash.delivery_added')` pour un libellé de formulaire, un message flash ou un indicateur, `$translator->trans('chart.boiler')` dans un service. Validator, Form et Security fournissent leurs propres messages en français.

- **Ajouter un texte** : écrire la clé dans le template ou le code, lancer `bin/console translation:extract --force --domain=messages --format=xlf fr`, puis remplacer `__la.clé` par le texte dans le fichier. Sans `--domain=messages`, la commande copie aussi les messages de Validator et de Security dans `translations/`.
- **Une clé s'écrit en toutes lettres** : `debug:translation` ne voit pas une clé calculée ou portée par une variable. Un test échoue pour une clé sans traduction, et pour une traduction que le code n'utilise plus.
- **Une autre langue** : copier le fichier sous `messages+intl-icu.<langue>.xlf`, traduire les `<target>`, puis changer `default_locale` et `enabled_locales` dans `config/packages/framework.yaml`. `enabled_locales` limite le cache de traduction aux langues servies.
- **Hors requête, la langue est `default_locale`** : le libellé inscrit au journal des réglages, les noms de l'appareil et des entités publiés vers Home Assistant (`home_assistant.entity.*`) et les libellés de `app:collect` viennent du catalogue.
- **Ce qui reste en français hors du catalogue** : les autres textes de la sortie des commandes, les journaux et les messages d'exception. Les nombres gardent la virgule décimale (`twig.number_format`, et `ReadValue::display` pour les valeurs relevées) et les dates le format jour/mois/année.

## Comptes

Toutes les pages demandent une connexion, sur `/login`. Les comptes sont en base, table `user_account`, et se gèrent en console, dans un terminal interactif :

```bash
php bin/console app:user:save lecture
php bin/console app:user:save admin --admin
php bin/console app:user:remove lecture
```

`app:user:save` demande deux fois le mot de passe, d'au moins 12 caractères, sans l'afficher. Un nouveau compte est en lecture seule, sauf avec `--admin`. Sur un compte existant, la commande remplace le mot de passe et ne change le rôle qu'avec `--admin` ou `--reader`. Le rôle administrateur est exigé pour tout POST sous `/deliveries` (livraisons, contrôles du silo) et `/settings` (journal des réglages), par `#[IsGranted]` sur `DeliveryController` et `SettingChangeController`.

Après 5 échecs en 15 minutes pour un même identifiant depuis une même adresse, la connexion est refusée un moment. Les sessions sont des fichiers dans `data/sessions`, gardés 7 jours d'inactivité ; « Rester connecté » garde la connexion 30 jours. Leurs cookies valent pour tout le domaine : un reverse proxy qui sert l'application sous un préfixe les y limite, pour qu'ils ne partent pas vers les autres applications du même domaine. La déconnexion est un formulaire POST avec jeton CSRF.

En production, dans le conteneur du worker : `docker exec -it suivi-worker php bin/console app:user:save <identifiant>`.

## Mise en production

L'image de production se construit depuis `docker/php/Dockerfile`, cible `prod`. Elle sert deux conteneurs :

- l'application web, FrankenPHP sur le port 80, à placer derrière un reverse proxy qui termine le HTTPS, fixe lui-même l'en-tête `X-Forwarded-Prefix` (vide à la racine) et, s'il la sert sous un préfixe, retire ce préfixe de l'URI, l'envoie dans cet en-tête et y limite les cookies ;
- le worker, même image, avec la commande `sh -c "php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration && exec php bin/console messenger:consume scheduler_default async --time-limit=86400"` : il applique les migrations puis lance la collecte horaire et la publication MQTT.

Les deux partagent un volume monté sur `/app/data` (base, archive des journaux, verrous) et `LOCK_DSN=flock:///app/data/locks` : avec le répertoire temporaire par défaut, propre à chaque conteneur, le verrou n'empêcherait pas une lecture de la page Maintenant pendant la collecte.

| Variable | Rôle |
|---|---|
| `APP_SECRET` | secret Symfony, 32 caractères aléatoires |
| `TOUCH_URL` | adresse du Touch sur le LAN, par exemple `http://192.0.2.10:88` |
| `TOUCH_USERNAME`, `TOUCH_PASSWORD` | compte de l'interface web de la chaudière |
| `TOUCH_TIMEZONE` | fuseau de l'horloge du Touch, `Europe/Paris` par défaut |
| `PELLET_GRAMS_PER_AUGER_SECOND` | débit de la vis, positif, à étalonner, avec un point décimal (`1.35`, pas `1,35`) ; voir [Livraisons de granulés](#livraisons-de-granulés) |
| `DELIVERY_LEAD_DAYS` | jours entre la commande de granulés et la livraison, `21` par défaut |
| `LEGIONELLA_TEMPERATURE` | cible de la montée hebdomadaire du ballon, `65` par défaut |
| `MQTT_DSN` | `mqtt://utilisateur:mot-de-passe@hôte:1883` ; vide, rien n'est publié |
| `TRUSTED_PROXIES` | adresses du reverse proxy, par exemple `private_ranges` ; sans elles, `X-Forwarded-Prefix` est ignoré |
| `LOCK_DSN` | `flock:///app/data/locks` sur les deux conteneurs |

### Images de base

Les tags fixent la version mineure et laissent passer les correctifs :

- `dunglas/frankenphp:1.14-php8.5-trixie` : FrankenPHP 1.14, PHP 8.5, Debian trixie. Les correctifs de FrankenPHP (1.14.x), de PHP (8.5.x) et les mises à jour de sécurité de Debian arrivent par une simple reconstruction. Une nouvelle version mineure de FrankenPHP, de PHP ou de Debian demande de changer le tag dans `docker/php/Dockerfile`, donc un commit relu. Un tag flottant comme `1-php8.5` changerait de version mineure, voire de distribution, sans que le dépôt le montre. Un digest `@sha256` ne laisserait passer aucun correctif sans commit.

Construire avec `docker build --pull` oblige à demander au registre la version actuelle du tag de base, au lieu de celle déjà en cache. BuildKit garde l'image FrankenPHP dans son cache de build sans la ranger parmi les images : son sha se lit dans la ligne `FROM` du build, et ce qui tourne se lit dans le conteneur :

```bash
frankenphp version; php -v | head -1; . /etc/os-release; echo "$PRETTY_NAME"
```

### Choix de configuration

- **Préfixe porté par le reverse proxy** : l'application vit à `/` et ne connaît aucun préfixe. Pour la servir sous un chemin, le proxy retire ce chemin de l'URI, l'envoie dans `X-Forwarded-Prefix` (`trusted_headers`) et y limite les cookies (`proxy_cookie_path` avec nginx) ; Symfony et AssetMapper écrivent alors les liens, les redirections et les assets avec le préfixe. Le proxy fixe toujours cet en-tête lui-même, vide quand il sert l'application à `/` (`proxy_set_header X-Forwarded-Prefix "";` avec nginx) : transmis tel que le visiteur l'envoie, l'en-tête laisserait le visiteur choisir le préfixe écrit dans tous les liens de la page.
- **CSRF en session** : un reverse proxy qui envoie `Referrer-Policy: no-referrer` fait poster les formulaires avec `Origin: null`. Le CSRF sans état de Symfony, qui compare l'origine, refuserait alors la saisie.
- **SQLite** : une ligne par minute, environ 525 000 lignes par an. Le web et le worker partagent le fichier dans le même volume.
- **Collecte horaire** : les journaux donnent déjà la minute ; une collecte par heure suffit, avec un Touch qui n'en garde que 4 à 5 jours. Le Scheduler est `stateful` (`scheduler.schedules.default`) : après un arrêt, il rattrape la dernière exécution manquée, et un seul worker l'exécute à la fois. Ce rattrapage part dès le démarrage du worker, quand la chaudière peut ne pas encore être joignable, après une coupure de courant par exemple. Sur un échec, Messenger retente donc la collecte après environ 30, 60 puis 120 s : la tâche passe par le transport `async` (`#[AsPeriodicTask(transports: 'async')]`), dont le `retry_strategy` fixe le premier délai à 30 s et garde les défauts de Symfony (3 nouveaux essais, délai doublé, 10 % d'aléa). Entre deux essais, le worker et le verrou sont libres : la publication de chaque minute continue. Une chaudière qui répond par une erreur n'est pas retentée (`TouchConnectionException` est une `UnrecoverableExceptionInterface`). Un échec survenu après l'enregistrement du relevé (publication des réglages, contrôle de l'horloge) ne l'est pas non plus : `Collect` le relance en `UnrecoverableMessageHandlingException`, sinon chaque nouvel essai enregistrerait un relevé de plus. Après le dernier essai, le message est retiré et l'échec journalisé ; la collecte de l'heure suivante reprend les journaux manqués. Le transport `async` est la table `messenger_messages` de la base (`symfony/doctrine-messenger`), créée à son premier usage : le worker doit consommer `scheduler_default` et `async`. Les messages planifiés suivent le routage de Messenger (`scheduler.use_messenger_routing: true`, le défaut de Symfony 9.0 qu'il faut fixer depuis la 8.2) : sans transport, comme la publication de chaque minute, le worker les traite lui-même.

## Qualité

```bash
./castor test:run          # ou php bin/phpunit
./castor quality:phpstan   # ou vendor/bin/phpstan analyse
./castor quality:rector --dry-run   # ou vendor/bin/rector --dry-run ; sans --dry-run, applique les changements
```

`rector.php` applique les sets PHP 8.5 et ceux de Symfony, Doctrine et PHPUnit déduits des versions installées, sur les dossiers de `rector-paths.php`, la seule liste, que `castor.php` lit aussi. Il lit le container compilé `var/cache/dev/App_KernelDevDebugContainer.xml` quand il existe : sans lui (clone neuf, worktree, `var/` vidé), Rector tourne quand même et seules les règles qui ont besoin du container s'en passent ; un `bin/console cache:warmup` en dev le régénère. `config/reference.php`, généré par Symfony, est exclu.

Les tests simulent la chaudière (`tests/Touch/SimulatedBoiler.php`, branchée sur HttpClient en environnement de test) : connexion, session expirée, identifiants refusés, lecture des variables, téléchargement des journaux.

`phpunit.dist.xml` porte `memory_limit` à 512 Mo : avec un cache vide et Xdebug, la compilation du thème de formulaire Twig dépasse les 128 Mo par défaut et arrête le processus en plein test.
