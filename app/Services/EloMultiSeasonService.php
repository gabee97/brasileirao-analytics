<?php

namespace App\Services;

use InvalidArgumentException;

class EloMultiSeasonService
{
    public function __construct(
        private readonly EloRatingService $eloService,
        private readonly EloSeasonTransitionService $transitionService
    ) {}

    public function calculate(
        array $seasons,
        float $k = 20,
        float $homeAdvantage = 70,
        float $retention = 1.0
    ): array {
        if (empty($seasons)) {
            throw new InvalidArgumentException(
                'Informe pelo menos uma temporada.'
            );
        }

        $results = [];
        $previousRanking = null;
        $previousYear = null;

        foreach ($seasons as $season) {
            if (
                !is_array($season)
                || !isset($season['year'], $season['teams'], $season['matches'])
                || !is_int($season['year'])
                || !is_array($season['teams'])
                || !is_array($season['matches'])
            ) {
                throw new InvalidArgumentException(
                    'Estrutura de temporada inválida.'
                );
            }

            $year = $season['year'];

            if ($previousYear !== null && $year <= $previousYear) {
                throw new InvalidArgumentException(
                    'As temporadas devem estar em ordem crescente.'
                );
            }

            $teams = $season['teams'];

            // Aplica a transição apenas após a primeira temporada.
            if ($previousRanking !== null) {
                $teams = $this->transitionService->prepareNextSeason(
                    $teams,
                    $previousRanking,
                    $retention
                );
            }

            // Calcula a temporada com os ratings preparados.
            $result = $this->eloService->calculate(
                $teams,
                $season['matches'],
                [
                    'k' => $k,
                    'home_advantage' => $homeAdvantage,
                ]
            );

            // Guarda também os ratings de entrada.
            $results[$year] = [
                'initial_teams' => $teams,
                'ranking' => $result['ranking'],
                'history' => $result['history'],
            ];

            $previousRanking = $result['ranking'];
            $previousYear = $year;
        }

        return $results;
    }
}
