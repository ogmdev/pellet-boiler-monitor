<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:user:save', description: 'Crée un compte, ou change le mot de passe d\'un compte existant ; son rôle ne change qu\'avec --admin ou --reader.')]
final readonly class SaveUserCommand
{
    public const int MINIMUM_PASSWORD_LENGTH = 12;

    public function __construct(
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        InputInterface $input,
        #[Argument(description: 'Identifiant du compte')]
        string $username,
        #[Option(description: 'Autorise les modifications : livraisons, silo, réglages')]
        bool $admin = false,
        #[Option(description: 'Limite le compte à la consultation, rôle par défaut d\'un nouveau compte')]
        bool $reader = false,
    ): int {
        $username = UserRepository::normalizeUsername($username);
        if ('' === $username) {
            $io->error('L\'identifiant est vide.');

            return Command::FAILURE;
        }
        if ($admin && $reader) {
            $io->error('Choisissez --admin ou --reader, pas les deux.');

            return Command::FAILURE;
        }
        if (!$input->isInteractive()) {
            $io->error('Le mot de passe se saisit au clavier : lancez la commande dans un terminal interactif (docker compose run, sans -T).');

            return Command::FAILURE;
        }

        $password = $io->askHidden('Mot de passe');
        if (!\is_string($password) || mb_strlen($password) < self::MINIMUM_PASSWORD_LENGTH) {
            $io->error(\sprintf('Le mot de passe doit compter au moins %d caractères.', self::MINIMUM_PASSWORD_LENGTH));

            return Command::FAILURE;
        }
        if ($io->askHidden('Mot de passe, de nouveau') !== $password) {
            $io->error('Les deux mots de passe diffèrent.');

            return Command::FAILURE;
        }

        $user = $this->users->findByUsername($username);
        if (!$user instanceof User) {
            $user = new User($username, '', $admin);
            $this->entityManager->persist($user);
        } elseif ($admin || $reader) {
            $user->grantAdmin($admin);
        }
        $user->changePassword($this->hasher->hashPassword($user, $password));
        $this->entityManager->flush();

        $io->success(\sprintf('Compte %s enregistré, %s.', $username, $user->isAdmin() ? 'administrateur' : 'en lecture seule'));

        return Command::SUCCESS;
    }
}
