<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

trait SignedIn
{
    private static function signIn(KernelBrowser $client, bool $admin = true): void
    {
        $container = static::getContainer();
        $users = $container->get(UserRepository::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        $username = $admin ? 'admin' : 'reader';
        $user = $users->findByUsername($username);
        if (null === $user) {
            $user = new User($username, 'unused', $admin);
            $entityManager->persist($user);
            $entityManager->flush();
        }

        $client->loginUser($user);
    }
}
