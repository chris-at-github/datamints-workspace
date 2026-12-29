<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TicketType;
use App\Repository\TicketGroupRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A helpdesk team or project of Odoo, shared by all users.
 */
#[ORM\Entity(repositoryClass: TicketGroupRepository::class)]
#[ORM\Table(name: 'odoo_group')]
#[ORM\UniqueConstraint(fields: ['type', 'odooId'])]
class TicketGroup
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Customer of a project, teams have none in Odoo.
    #[ORM\Column(length: 255)]
    private string $customer = '';

    public function __construct(
        #[ORM\Column(length: 16)]
        private TicketType $type,
        #[ORM\Column]
        private int $odooId,
        #[ORM\Column(length: 255)]
        private string $name,
    ) {
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function setCustomer(string $customer): void
    {
        $this->customer = $customer;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): TicketType
    {
        return $this->type;
    }

    public function getOdooId(): int
    {
        return $this->odooId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCustomer(): string
    {
        return $this->customer;
    }
}
