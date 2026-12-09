<?php

namespace App\Tests\Security;

/**
 * Connexion : protection contre le brute-force du mot de passe.
 */
final class LoginSecurityTest extends SecurityTestCase
{
    private function attemptLogin(string $mail, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->filter('form')->form([
            '_username' => $mail,
            '_password' => $password,
        ]);
        $this->client->submit($form);
    }

    public function testUserCanLogIn(): void
    {
        $user = $this->createUser([], 'bonmotdepasse');

        $this->attemptLogin((string) $user->getMail(), 'bonmotdepasse');
        $this->client->request('GET', '/profil');

        self::assertResponseIsSuccessful();
    }

    public function testLoginIsBlockedAfterTooManyFailedAttempts(): void
    {
        $user = $this->createUser([], 'bonmotdepasse');

        for ($i = 0; $i < 5; ++$i) {
            $this->attemptLogin((string) $user->getMail(), 'mauvais'.$i);
        }

        // Même avec le bon mot de passe, la 6e tentative de la minute est refusée.
        $this->attemptLogin((string) $user->getMail(), 'bonmotdepasse');
        $this->client->request('GET', '/profil');

        self::assertResponseRedirects('/login');
    }
}
