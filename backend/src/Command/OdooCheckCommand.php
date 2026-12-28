<?php

declare(strict_types=1);

namespace App\Command;

use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooClientFactory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:odoo:check', description: 'Checks the connection to Odoo with ODOO_API_KEY, read-only')]
final readonly class OdooCheckCommand
{
    public function __construct(
        private OdooClientFactory $clientFactory,
        #[Autowire(env: 'ODOO_API_KEY')]
        #[\SensitiveParameter]
        private string $apiKey,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $user = $this->clientFactory->create($this->apiKey)->getUser();
        } catch (OdooException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success('Connected to Odoo.');
        $io->definitionList(
            ['User id' => (string) $user->id],
            ['Language' => $user->language ?? 'not set'],
            ['Time zone' => $user->timeZone ?? 'not set'],
        );

        return Command::SUCCESS;
    }
}
