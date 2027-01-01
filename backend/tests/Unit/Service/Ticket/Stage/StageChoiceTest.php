<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket\Stage;

use App\Dto\Odoo\OdooReference;
use App\Dto\Odoo\OdooStage;
use App\Dto\Odoo\OdooTicketStage;
use App\Dto\Ticket\StageOption;
use App\Enum\KnownStage;
use App\Service\Ticket\Stage\StageChoice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StageChoiceTest extends TestCase
{
    private const array TEAM = ['🆕 Neu', 'Neu ohne Mail', '🔵 In Bearbeitung', 'Warten auf Kundeninfo', 'Testen', 'Zur Abnahme', 'Erledigt'];

    /**
     * @param list<string> $stages
     * @param list<string> $expected
     */
    #[DataProvider('provideOptions')]
    public function testOffersStages(array $stages, string $current, array $expected): void
    {
        $selection = (new StageChoice())->select($this->createTicket($stages, $current), null);

        self::assertSame($expected, array_map(static fn (StageOption $option): string => $option->name, $selection->options));
        self::assertSame($current, $selection->current?->name);
        self::assertNull($selection->proposed);
    }

    /**
     * @return iterable<string, array{list<string>, string, list<string>}>
     */
    public static function provideOptions(): iterable
    {
        yield 'only known stages' => [self::TEAM, 'Neu ohne Mail', ['🔵 In Bearbeitung', 'Warten auf Kundeninfo', 'Zur Abnahme']];
        yield 'without the current one' => [self::TEAM, 'Zur Abnahme', ['🔵 In Bearbeitung', 'Warten auf Kundeninfo']];
        yield 'every open stage without a known one for the customer' => [['Backlog', 'In Bearbeitung', 'Review', 'Erledigt'], 'Backlog', ['In Bearbeitung', 'Review']];
        yield 'similar names are others' => [['Backlog', 'Abnahme', 'Archiv'], 'Backlog', ['Abnahme']];
        yield 'closed by name' => [['Backlog', 'In Bearbeitung', 'Erledigt'], 'Erledigt', []];
        yield 'stage of another team' => [self::TEAM, 'Somewhere else', []];
    }

    public function testNeverOffersFoldedStagesOrThoseThatContactTheCustomer(): void
    {
        $stages = [new OdooStage(1, 'Backlog'), new OdooStage(2, 'In Bearbeitung', contactsCustomer: true), new OdooStage(3, 'Done', isFolded: true), new OdooStage(4, 'Review')];
        $choice = new StageChoice();

        self::assertSame([$stages[3]], $choice->findOptions(new OdooTicketStage(new OdooReference(1, 'Backlog'), $stages, 0)));
        self::assertSame([], $choice->findOptions(new OdooTicketStage(new OdooReference(3, 'Done'), $stages, 0)));
        self::assertSame([], $choice->findOptions(new OdooTicketStage(null, $stages, 0)));
    }

    /**
     * @param list<KnownStage> $expected
     */
    #[DataProvider('provideProposals')]
    public function testProposesStages(string $current, array $expected): void
    {
        $ticket = $this->createTicket(self::TEAM, $current);
        $choice = new StageChoice();

        self::assertSame($expected, $choice->findProposable($ticket));

        foreach (KnownStage::cases() as $stage) {
            self::assertSame(\in_array($stage, $expected, true), null !== $choice->select($ticket, $stage)->proposed);
        }
    }

    /**
     * @return iterable<string, array{string, list<KnownStage>}>
     */
    public static function provideProposals(): iterable
    {
        yield 'early stage' => ['Neu ohne Mail', [KnownStage::InProgress, KnownStage::Acceptance, KnownStage::Waiting]];
        yield 'in progress' => ['🔵 In Bearbeitung', [KnownStage::Acceptance, KnownStage::Waiting]];
        yield 'back from waiting' => ['Warten auf Kundeninfo', [KnownStage::InProgress, KnownStage::Acceptance]];
        yield 'back from acceptance' => ['Zur Abnahme', [KnownStage::InProgress, KnownStage::Waiting]];
        yield 'later stage is not set back' => ['Testen', [KnownStage::Acceptance, KnownStage::Waiting]];
        yield 'closed' => ['Erledigt', []];
    }

    /**
     * @param list<string> $names
     */
    private function createTicket(array $names, string $current): OdooTicketStage
    {
        $index = array_search($current, $names, true);

        return new OdooTicketStage(
            new OdooReference(false === $index ? 99 : $index + 1, $current),
            array_map(static fn (string $name, int $index): OdooStage => new OdooStage($index + 1, $name), $names, array_keys($names)),
            0,
        );
    }
}
