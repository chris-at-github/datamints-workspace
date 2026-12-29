<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OdooKeyStatus;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * An Odoo user who has signed in at least once.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Not returned by the password login, read when the API key is stored.
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $encryptedOdooKey = null;

    #[ORM\Column]
    private bool $odooKeyRejected = false;

    public function __construct(
        #[ORM\Column(unique: true)]
        private int $odooId,
        #[ORM\Column(length: 255)]
        private string $name,
        #[ORM\Column(length: 16, nullable: true)]
        private ?string $language = null,
        #[ORM\Column(length: 64, nullable: true)]
        private ?string $timeZone = null,
    ) {
    }

    /**
     * The session only keeps the ids, everything else is loaded from the database with each request.
     *
     * @return array{id: int|null, odooId: int}
     */
    public function __serialize(): array
    {
        return ['id' => $this->id, 'odooId' => $this->odooId];
    }

    /**
     * @param array{id: int|null, odooId: int} $data
     */
    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->odooId = $data['odooId'];
    }

    public function updateProfile(string $name, ?string $language, ?string $timeZone): void
    {
        $this->name = $name;
        $this->language = $language;
        $this->timeZone = $timeZone;
    }

    public function storeOdooKey(string $encryptedKey, ?string $email): void
    {
        $this->encryptedOdooKey = $encryptedKey;
        $this->odooKeyRejected = false;
        $this->email = $email;
    }

    public function setOdooKeyRejected(bool $rejected): void
    {
        $this->odooKeyRejected = $rejected;
    }

    public function getOdooKeyStatus(): OdooKeyStatus
    {
        return match (true) {
            null === $this->encryptedOdooKey => OdooKeyStatus::Missing,
            $this->odooKeyRejected => OdooKeyStatus::Rejected,
            default => OdooKeyStatus::Valid,
        };
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOdooId(): int
    {
        return $this->odooId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function getTimeZone(): ?string
    {
        return $this->timeZone;
    }

    public function getEncryptedOdooKey(): ?string
    {
        return $this->encryptedOdooKey;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->odooId;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }
}
