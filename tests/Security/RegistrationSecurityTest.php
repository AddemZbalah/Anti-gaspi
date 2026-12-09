<?php

namespace App\Tests\Security;

use App\Entity\User;
use App\Repository\UserRepository;

/**
 * Inscriptions client et commerçant : RegistrationFormType partagé (CSRF, contraintes, haché).
 */
final class RegistrationSecurityTest extends SecurityTestCase
{
    public function testClientRegistrationStoresHashedPassword(): void
    {
        $mail = $this->uniqueMail();
        $this->submitRegistration(['mail' => $mail]);

        self::assertResponseRedirects('/login');
        $user = $this->findUser($mail);
        self::assertNotNull($user);
        self::assertTrue(password_verify('motdepasse123', (string) $user->getPassword()));
        self::assertNotNull($user->getCguValidated());
        self::assertNotContains('ROLE_MERCHANT', $user->getRoles());
    }

    public function testClientRegistrationRejectsDuplicateMail(): void
    {
        $existing = $this->createUser();
        $this->submitRegistration(['mail' => (string) $existing->getMail()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'déjà utilisée');
    }

    public function testClientRegistrationRequiresCguShortPasswordAndToken(): void
    {
        $mail = $this->uniqueMail();
        $this->submitRegistration(['mail' => $mail, 'cgu' => null]);
        $this->submitRegistration(['mail' => $mail, 'plainPassword' => ['first' => 'court', 'second' => 'court']]);
        $this->submitRegistration(['mail' => $mail], withToken: false);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->findUser($mail));
    }

    public function testGuestCommerceRegistrationCreatesMerchantAccount(): void
    {
        $mail = $this->uniqueMail();
        $crawler = $this->client->request('GET', '/commerce/register');
        $form = $crawler->filter('form[name="commerce"]')->form([
            'commerce[account][mail]' => $mail,
            'commerce[account][plainPassword][first]' => 'motdepasse123',
            'commerce[account][plainPassword][second]' => 'motdepasse123',
            'commerce[name]' => 'Boulangerie test',
            'commerce[category]' => 'Boulangerie',
            'commerce[address]' => '1 rue de la Paix, Paris',
            'commerce[account][cgu]' => true,
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects('/login');
        $user = $this->findUser($mail);
        self::assertNotNull($user);
        self::assertContains('ROLE_MERCHANT', $user->getRoles());
        self::assertTrue(password_verify('motdepasse123', (string) $user->getPassword()));
        self::assertCount(1, $user->getCommerces());
    }

    public function testGuestCommerceRegistrationRejectsDuplicateMail(): void
    {
        $existing = $this->createUser();
        $crawler = $this->client->request('GET', '/commerce/register');
        $form = $crawler->filter('form[name="commerce"]')->form([
            'commerce[account][mail]' => (string) $existing->getMail(),
            'commerce[account][plainPassword][first]' => 'motdepasse123',
            'commerce[account][plainPassword][second]' => 'motdepasse123',
            'commerce[name]' => 'Doublon',
            'commerce[category]' => 'Boulangerie',
            'commerce[address]' => '1 rue de la Paix, Paris',
            'commerce[account][cgu]' => true,
        ]);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'déjà utilisée');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function submitRegistration(array $overrides, bool $withToken = true): void
    {
        $crawler = $this->client->request('GET', '/register');
        $fields = array_merge([
            'plainPassword' => ['first' => 'motdepasse123', 'second' => 'motdepasse123'],
            'cgu' => '1',
        ], $overrides);
        if ($withToken) {
            $fields['_token'] = (string) $crawler->filter('input[name="registration_form[_token]"]')->attr('value');
        }
        $this->client->request('POST', '/register', ['registration_form' => array_filter($fields, static fn (mixed $v): bool => null !== $v)]);
    }

    private function uniqueMail(): string
    {
        return sprintf('inscription-%s@example.test', bin2hex(random_bytes(6)));
    }

    private function findUser(string $mail): ?User
    {
        $this->em()->clear();

        return static::getContainer()->get(UserRepository::class)->findOneBy(['mail' => $mail]);
    }
}
