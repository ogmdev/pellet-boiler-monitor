<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\SettingChange;
use App\Entity\User;
use App\Form\Data\SettingChangeData;
use App\Form\SettingChangeType;
use App\Monitoring\Comparison;
use App\Repository\SettingChangeRepository;
use App\Touch\BoilerTimezone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/settings')]
#[IsGranted(User::ROLE_ADMIN, methods: ['POST'])]
final class SettingChangeController extends AbstractController
{
    public function __construct(
        private readonly BoilerTimezone $timezone,
    ) {
    }

    #[Route('', name: 'app_setting_changes', methods: ['GET'])]
    public function index(SettingChangeRepository $settingChanges): Response
    {
        return $this->render('setting_change/index.html.twig', ['settingChanges' => $settingChanges->mostRecent()]);
    }

    #[Route('/new', name: 'app_setting_change_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager, ClockInterface $clock): Response
    {
        $data = SettingChangeData::at($clock->withTimeZone('UTC')->now());
        $form = $this->createForm(SettingChangeType::class, $data, ['timezone' => $this->timezone->getName()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $settingChange = $data->toSettingChange();
            $entityManager->persist($settingChange);
            $entityManager->flush();
            $this->addFlash('success', t('flash.setting_change_added'));

            return $this->redirectToRoute('app_setting_change', ['id' => $settingChange->getId()]);
        }

        return $this->render('setting_change/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/{days}', name: 'app_setting_change', requirements: ['id' => '\d+', 'days' => '\d+'], defaults: ['days' => 7], methods: ['GET'])]
    public function show(SettingChange $settingChange, int $days, Comparison $comparison): Response
    {
        $days = max(1, min(60, $days));

        return $this->render('setting_change/show.html.twig', [
            'settingChange' => $settingChange,
            'days' => $days,
            'comparison' => $comparison->around($settingChange, $days),
            'indicators' => Comparison::indicators(),
        ]);
    }
}
