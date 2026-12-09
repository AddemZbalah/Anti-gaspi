<?php

namespace App\Tests\Security;

use App\Entity\User;
use App\Repository\UserRepository;

/**
 * Administration EasyAdmin : accès réservé et mots de passe jamais stockés en clair.
 */
final class AdminSecurityTest extends SecurityTestCase
{
    public function testAdminIsForbiddenToNonAdmins(): void
    {
        $this->client->loginUser($this->createUser(['ROLE_MERCHANT']));
        $this->client->request('GET', '/admin/user');

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Faille : le CRUD généré exposait le champ password tel quel, un compte créé depuis
     * l'admin aurait eu son mot de passe enregistré en clair.
     */
    public function testUserCreatedFromAdminHasHashedPassword(): void
    {
        $this->client->loginUser($this->createUser(['ROLE_ADMIN']));
        $crawler = $this->client->request('GET', '/admin/user/new');
        self::assertResponseIsSuccessful();

        $mail = sprintf('admin-new-%s@example.test', bin2hex(random_bytes(6)));
        $form = $crawler->filter('form[name="User"]')->form([
            'User[mail]' => $mail,
            'User[password][first]' => 'motdepasseclair',
            'User[password][second]' => 'motdepasseclair',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects();

        $created = static::getContainer()->get(UserRepository::class)->findOneBy(['mail' => $mail]);
        self::assertInstanceOf(User::class, $created);
        self::assertNotSame('motdepasseclair', $created->getPassword());
        self::assertTrue(password_verify('motdepasseclair', (string) $created->getPassword()));
        self::assertNotNull($created->getCreatedAt());
    }

    public function testAdminCommercePagesRender(): void
    {
        $commerce = $this->createCommerce($this->createUser(['ROLE_MERCHANT']));
        $this->client->loginUser($this->createUser(['ROLE_ADMIN']));

        foreach (['/admin/commerce', sprintf('/admin/commerce/%d', $commerce->getId()), sprintf('/admin/commerce/%d/edit', $commerce->getId())] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testEditingUserWithoutPasswordKeepsTheCurrentHash(): void
    {
        $target = $this->createUser();
        $oldHash = $target->getPassword();
        $this->client->loginUser($this->createUser(['ROLE_ADMIN']));

        $crawler = $this->client->request('GET', sprintf('/admin/user/%d/edit', $target->getId()));
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form[name="User"]')->form());
        self::assertResponseRedirects();

        /** @var User $target */
        $target = $this->reload($target);
        self::assertSame($oldHash, $target->getPassword());
    }
}
