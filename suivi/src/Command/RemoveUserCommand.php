<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:user:remove', description: 'Supprime un compte.')]
final readonly class RemoveUserCommand
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Identifiant du compte')]
        string $username,
    ): int {
        $username = UserRepository::normalizeUsername($username);
        $user = $this->users->findByUsername($username);
        if (!$user instanceof User) {
            $io->error(\sprintf('Aucun compte %s.', $username));

            return Command::FAILURE;
        }

        $this->entityManager->remove($user);
        $this->entityManager->flush();
        $io->success(\sprintf('Compte %s supprimé.', $username));

        return Command::SUCCESS;
    }
}
