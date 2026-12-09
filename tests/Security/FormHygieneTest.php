<?php

namespace App\Tests\Security;

use App\Entity\Commerce;
use App\Entity\CommerceImage;
use App\Entity\Preference;
use App\Entity\User;

/**
 * Saisies passées par des FormType (plus de $request->request lu à la main) :
 * photos (suppression / couverture), préférences, code de retrait.
 */
final class FormHygieneTest extends SecurityTestCase
{
    public function testMerchantCanDeleteAPhotoAndChooseTheCover(): void
    {
        $merchant = $this->createUser(['ROLE_MERCHANT']);
        $commerce = $this->createCommerce($merchant);
        [$first, $second, $third] = [$this->addImage($commerce, 0), $this->addImage($commerce, 1), $this->addImage($commerce, 2)];
        $this->client->loginUser($merchant);

        $this->submitCommerceEdit($commerce, [
            'deleteImages' => [(string) $first->getId()],
            'coverImage' => (string) $third->getId(),
        ]);

        self::assertResponseRedirects('/merchant');
        $this->em()->clear();
        $images = $this->em()->getRepository(CommerceImage::class)->findBy(['commerce' => $commerce->getId()], ['position' => 'ASC']);
        self::assertSame([$third->getId(), $second->getId()], array_map(static fn (CommerceImage $i): ?int => $i->getId(), $images));
    }

    /** Faille évitée : supprimer la photo d'un autre commerce en forgeant son identifiant. */
    public function testCannotDeleteThePhotoOfAnotherCommerce(): void
    {
        $merchant = $this->createUser(['ROLE_MERCHANT']);
        $commerce = $this->createCommerce($merchant);
        $this->addImage($commerce, 0);
        $foreign = $this->addImage($this->createCommerce($this->createUser(['ROLE_MERCHANT'])), 0);
        $this->client->loginUser($merchant);

        $this->submitCommerceEdit($commerce, ['deleteImages' => [(string) $foreign->getId()]]);

        self::assertResponseStatusCodeSame(422);
        $this->em()->clear();
        self::assertNotNull($this->em()->find(CommerceImage::class, $foreign->getId()));
    }

    public function testPreferencesAreSavedThroughTheForm(): void
    {
        $vegan = new Preference()->setName('vegan-'.bin2hex(random_bytes(3)));
        $this->em()->persist($vegan);
        $this->em()->flush();
        $user = $this->createUser();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/profil');
        $token = (string) $crawler->filter('input[name="preferences[_token]"]')->attr('value');
        $this->client->request('POST', '/profil/preferences', ['preferences' => [
            '_token' => $token,
            'preferences' => [(string) $vegan->getId()],
        ]]);

        self::assertResponseRedirects('/profil');
        /** @var User $user */
        $user = $this->reload($user);
        self::assertTrue($user->getPreferences()->contains($this->em()->find(Preference::class, $vegan->getId())));
    }

    public function testPreferencesRequireCsrfToken(): void
    {
        $vegan = new Preference()->setName('vegan-'.bin2hex(random_bytes(3)));
        $this->em()->persist($vegan);
        $this->em()->flush();
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('POST', '/profil/preferences', ['preferences' => ['preferences' => [(string) $vegan->getId()]]]);

        /** @var User $user */
        $user = $this->reload($user);
        self::assertCount(0, $user->getPreferences());
    }

    private function addImage(Commerce $commerce, int $position): CommerceImage
    {
        $image = new CommerceImage()->setFilename(sprintf('test-%s.jpg', bin2hex(random_bytes(4))))->setPosition($position);
        $commerce->addImage($image);
        $this->em()->persist($image);
        $this->em()->flush();

        return $image;
    }

    /**
     * @param array<string, mixed> $photoFields
     */
    private function submitCommerceEdit(Commerce $commerce, array $photoFields): void
    {
        $url = sprintf('/merchant/commerce/%d/modifier', $commerce->getId());
        $crawler = $this->client->request('GET', $url);
        $token = (string) $crawler->filter('input[name="commerce[_token]"]')->attr('value');

        $this->client->request('POST', $url, ['commerce' => [
            '_token' => $token,
            'name' => $commerce->getName(),
            'category' => $commerce->getCategory(),
            'address' => $commerce->getAddress(),
        ] + $photoFields]);
    }
}
