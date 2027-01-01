<?php

declare(strict_types=1);

namespace App\Service\Ticket\Claude;

use App\Dto\Ticket\TicketPassage;
use App\Exception\ApiProblemException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces single passages of a text, so what Claude does not name cannot change by accident.
 */
final readonly class TextPassages
{
    /**
     * All passages are searched in the text Claude has read, so their order does not matter.
     *
     * @param list<TicketPassage> $passages
     *
     * @throws ApiProblemException if a passage does not occur exactly once
     */
    public static function replace(string $text, array $passages): string
    {
        $places = [];

        foreach ($passages as $passage) {
            $count = '' === $passage->old ? 0 : substr_count($text, $passage->old);
            $start = '' === $passage->old ? false : strpos($text, $passage->old);

            if (false === $start) {
                throw self::createException('passage_not_found', \sprintf('The text does not contain "%s".', $passage->old));
            }

            // Also finds a second place that overlaps with the first one.
            if ($count > 1 || false !== strpos($text, $passage->old, $start + 1)) {
                throw self::createException('passage_ambiguous', \sprintf('The text contains "%s" more than once.', $passage->old));
            }

            $places[$start] = isset($places[$start]) ? throw self::createOverlapException() : $passage;
        }

        ksort($places);
        $result = '';
        $end = 0;

        foreach ($places as $start => $passage) {
            if ($start < $end) {
                throw self::createOverlapException();
            }

            $result .= substr($text, $end, $start - $end).$passage->new;
            $end = $start + \strlen($passage->old);
        }

        return $result.substr($text, $end);
    }

    private static function createOverlapException(): ApiProblemException
    {
        return self::createException('passages_overlap', 'Two passages overlap. Join them.');
    }

    private static function createException(string $code, string $message): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, $code, $message);
    }
}
