<?php

namespace App\Tests\Security;

use App\Entity\Commerce;
use App\Entity\Favorite;
use App\Entity\User;

/**
 * Compte utilisateur : profil, déconnexion, favoris, avis.
 */
final class AccountSecurityTest extends SecurityTestCase
{
    /**
     * Faille : avec une session volée (ou un ordinateur resté connecté), on pouvait changer
     * l'e-mail et le mot de passe du compte sans connaître le mot de passe actuel.
     */
    public function testChangingPasswordRequiresTheCurrentPassword(): void
    {
        $user = $this->createUser([], 'ancienmotdepasse');
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/profil');
        $token = (string) $crawler->filter('form:has(input[name="mail"]) input[name="_token"]')->attr('value');
        $this->client->request('POST', '/profil', [
            '_token' => $token,
            'mail' => $user->getMail(),
            'password' => 'nouveaumotdepasse',
            'password_confirmation' => 'nouveaumotdepasse',
            'current_password' => 'mauvais',
        ]);

        /** @var User $user */
        $user = $this->reload($user);
        self::assertSame($oldHash, $user->getPassword());
    }

    public function testChangingMailRequiresTheCurrentPassword(): void
    {
        $user = $this->createUser([], 'ancienmotdepasse');
        $oldMail = $user->getMail();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/profil');
        $token = (string) $crawler->filter('form:has(input[name="mail"]) input[name="_token"]')->attr('value');
        $this->client->request('POST', '/profil', [
            '_token' => $token,
            'mail' => 'pirate-'.bin2hex(random_bytes(4)).'@example.test',
        ]);

        /** @var User $user */
        $user = $this->reload($user);
        self::assertSame($oldMail, $user->getMail());
    }

    public function testProfileCanBeUpdatedWithTheCurrentPassword(): void
    {
        $user = $this->createUser([], 'ancienmotdepasse');
        $this->client->loginUser($user);
        $newMail = 'nouveau-'.bin2hex(random_bytes(4)).'@example.test';

        $crawler = $this->client->request('GET', '/profil');
        $token = (string) $crawler->filter('form:has(input[name="mail"]) input[name="_token"]')->attr('value');
        $this->client->request('POST', '/profil', [
            '_token' => $token,
            'mail' => $newMail,
            'current_password' => 'ancienmotdepasse',
        ]);

        /** @var User $user */
        $user = $this->reload($user);
        self::assertSame($newMail, $user->getMail());
    }

    public function testProfileUpdateRequiresCsrfToken(): void
    {
        $user = $this->createUser([], 'ancienmotdepasse');
        $oldMail = $user->getMail();
        $this->client->loginUser($user);

        $this->client->request('POST', '/profil', [
            'mail' => 'pirate-'.bin2hex(random_bytes(4)).'@example.test',
            'current_password' => 'ancienmotdepasse',
        ]);

        /** @var User $user */
        $user = $this->reload($user);
        self::assertSame($oldMail, $user->getMail());
    }

    /**
     * Faille (CSRF) : un simple lien ou une image <img src="/logout"> sur un autre site déconnectait l'utilisateur.
     */
    public function testLogoutWithoutCsrfTokenDoesNotLogOut(): void
    {
        $this->client->loginUser($this->createUser());

        $this->client->request('GET', '/logout', [], [], ['HTTP_REFERER' => 'https://site-malveillant.example/']);
        $this->client->request('GET', '/profil');

        self::assertResponseIsSuccessful();
    }

    public function testLogoutLinkLogsOut(): void
    {
        $this->client->loginUser($this->createUser());

        $crawler = $this->client->request('GET', '/profil');
        $href = (string) $crawler->filter('a[href^="/logout"]')->first()->attr('href');
        $this->client->request('GET', $href);
        $this->client->request('GET', '/profil');

        self::assertResponseRedirects('/login');
    }

    public function testFavoriteToggleRequiresCsrfToken(): void
    {
        $commerce = $this->createCommerce($this->createUser(['ROLE_MERCHANT']));
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('POST', '/commerce/'.$commerce->getId().'/favori');

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->em()->getRepository(Favorite::class)->findOneBy(['user' => $user, 'commerce' => $commerce]));
    }

    public function testCannotReviewACommerceWithoutHavingCollectedABasket(): void
    {
        $commerce = $this->createCommerce($this->createUser(['ROLE_MERCHANT']));
        $this->client->loginUser($this->createUser());

        $this->client->request('POST', '/commerce/'.$commerce->getId().'/avis', ['review' => ['rating' => 1, 'comment' => 'Faux avis']]);

        self::assertResponseRedirects('/mes-reservations');
        /** @var Commerce $commerce */
        $commerce = $this->reload($commerce);
        self::assertCount(0, $commerce->getReviews());
    }
}
