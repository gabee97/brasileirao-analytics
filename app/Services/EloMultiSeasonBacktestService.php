<?php

namespace App\Services;

use InvalidArgumentException;
use LogicException;

class EloMultiSeasonBacktestService
{
    public function __construct(
        private readonly EloMultiSeasonService $multiSeasonService,
        private readonly EloBacktestService $backtestService
    ) {}

    public function backtest(
        array $seasons,
        float $k = 20,
        float $homeAdvantage = 70,
        float $retention = 1.0
    ): array {
        // 1. Processa todas as temporadas sequencialmente.
        $seasonResults = $this->multiSeasonService->calculate(
            $seasons,
            $k,
            $homeAdvantage,
            $retention
        );

        // 2. Indexa as partidas por temporada e identificador.
        $matchesBySeason = [];

        foreach ($seasons as $season) {
            $year = $season['year'];

            foreach ($season['matches'] as $match) {
                $matchesBySeason[$year][(string) $match['id']] = $match;
            }
        }

        $allEvaluations = [];
        $seasonMetrics = [];

        // 3. Avalia cada partida utilizando os ratings anteriores.
        foreach ($seasonResults as $year => $seasonResult) {
            $seasonEvaluations = [];

            foreach ($seasonResult['history'] as $history) {
                $matchId = (string) $history['match_id'];

                $match = $matchesBySeason[$year][$matchId] ?? null;

                if ($match === null) {
                    throw new LogicException(
                        "Partida {$matchId} não encontrada na temporada {$year}."
                    );
                }

                $evaluation = $this->backtestService->evaluateMatch(
                    $history['home_elo_before'],
                    $history['away_elo_before'],
                    $match['home_goals'],
                    $match['away_goals'],
                    $homeAdvantage
                );

                $seasonEvaluations[] = [
                    'season' => $year,
                    'match_id' => $history['match_id'],
                    'played_at' => $history['played_at'],
                    ...$evaluation,
                ];
            }

            if ($seasonEvaluations === []) {
                throw new InvalidArgumentException(
                    "A temporada {$year} não possui partidas para backtest."
                );
            }

            // 4. Calcula as métricas individuais da temporada.
            $seasonMetrics[$year] = [
                'matches_evaluated' => count($seasonEvaluations),
                'mse' => $this->backtestService->calculateMse(
                    $seasonEvaluations
                ),
                'baseline_mse' => $this->backtestService->calculateBaselineMse(
                    $seasonEvaluations
                ),
                'home_baseline_mse' => $this->backtestService
                    ->calculateHomeBaselineMse(
                        $seasonEvaluations,
                        $homeAdvantage
                    ),
            ];

            // 5. Consolida as avaliações.
            $allEvaluations = array_merge(
                $allEvaluations,
                $seasonEvaluations
            );
        }

        // 6. Calcula as métricas gerais utilizando todas as partidas.
        return [
            'seasons_evaluated' => count($seasonResults),
            'matches_evaluated' => count($allEvaluations),

            'mse' => $this->backtestService->calculateMse(
                $allEvaluations
            ),

            'baseline_mse' => $this->backtestService->calculateBaselineMse(
                $allEvaluations
            ),

            'home_baseline_mse' => $this->backtestService
                ->calculateHomeBaselineMse(
                    $allEvaluations,
                    $homeAdvantage
                ),

            'season_metrics' => $seasonMetrics,
            'evaluations' => $allEvaluations,
        ];
    }
}
