<?php

declare(strict_types=1);

namespace App\Service\Odoo;

use App\Dto\Odoo\OdooIdentity;
use App\Entity\User;
use App\Enum\OdooConnectionStatus;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooForeignKeyException;
use App\Exception\Odoo\OdooKeyDecryptionException;
use App\Exception\Odoo\OdooMissingKeyException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Exception\Odoo\OdooUnreachableException;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Connects the users of the workspace with their Odoo users.
 */
final readonly class OdooAccount
{
    public function __construct(
        private OdooClientFactory $clientFactory,
        private OdooKeyCipher $cipher,
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Creates the user with the first login and refreshes the profile with every other.
     */
    public function saveUser(OdooIdentity $identity): User
    {
        $user = $this->userRepository->findByOdooId($identity->id) ?? new User($identity->id, $identity->name);
        $user->updateProfile($identity->name, $identity->language, $identity->timeZone);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    /**
     * Stores the key only if Odoo accepts it for this user.
     *
     * @throws OdooException
     */
    public function storeKey(User $user, #[\SensitiveParameter] string $apiKey): void
    {
        // Copied keys often have a space or a line break at the end.
        $apiKey = trim($apiKey);
        $client = $this->clientFactory->create($apiKey);

        if ($client->getUser()->id !== $user->getOdooId()) {
            throw new OdooForeignKeyException('The Odoo API key belongs to another user.');
        }

        $records = $client->call('res.users', 'read', ['ids' => [$user->getOdooId()], 'fields' => ['email']]);
        $email = \is_array($records) ? ($records[0]['email'] ?? null) : null;

        $user->storeOdooKey($this->cipher->encrypt($apiKey, $user->getOdooId()), \is_string($email) && '' !== $email ? $email : null);
        $this->entityManager->flush();
    }

    /**
     * Creates a client that acts for the user and remembers if Odoo no longer accepts the key.
     *
     * @throws OdooException
     */
    public function createClient(User $user): OdooClient
    {
        $encryptedKey = $user->getEncryptedOdooKey();

        if (null === $encryptedKey) {
            throw new OdooMissingKeyException('The Odoo API key is missing.');
        }

        $rememberRejection = function () use ($user): void {
            $user->setOdooKeyRejected(true);
            $this->entityManager->flush();
        };

        try {
            $apiKey = $this->cipher->decrypt($encryptedKey, $user->getOdooId());
        } catch (OdooKeyDecryptionException $exception) {
            $rememberRejection();

            throw new OdooUnauthorizedException('The stored Odoo API key can no longer be used.', previous: $exception);
        }

        return $this->clientFactory->create($apiKey, $rememberRejection);
    }

    /**
     * Asks Odoo and remembers whether the key is still accepted.
     *
     * @throws OdooException
     */
    public function checkConnection(User $user): OdooConnectionStatus
    {
        $encryptedKey = $user->getEncryptedOdooKey();

        if (null === $encryptedKey) {
            return OdooConnectionStatus::KeyMissing;
        }

        try {
            $this->clientFactory->create($this->cipher->decrypt($encryptedKey, $user->getOdooId()))->getUser();
            $status = OdooConnectionStatus::Connected;
        } catch (OdooUnauthorizedException|OdooKeyDecryptionException) {
            $status = OdooConnectionStatus::KeyRejected;
        } catch (OdooUnreachableException) {
            return OdooConnectionStatus::Unreachable;
        }

        $user->setOdooKeyRejected(OdooConnectionStatus::KeyRejected === $status);
        $this->entityManager->flush();

        return $status;
    }
}
