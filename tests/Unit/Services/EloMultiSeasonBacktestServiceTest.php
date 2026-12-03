<?php

namespace Tests\Unit\Services;

use App\Services\EloBacktestService;
use App\Services\EloMultiSeasonBacktestService;
use App\Services\EloMultiSeasonService;
use App\Services\EloRatingService;
use App\Services\EloSeasonTransitionService;
use PHPUnit\Framework\TestCase;

class EloMultiSeasonBacktestServiceTest extends TestCase
{
    public function test_backtests_multiple_seasons_using_ratings_before_each_match(): void
    {
        $elo = new EloRatingService();

        $service = new EloMultiSeasonBacktestService(
            new EloMultiSeasonService(
                $elo,
                new EloSeasonTransitionService()
            ),
            new EloBacktestService($elo)
        );

        $seasons = [
            [
                'year' => 2022,
                'teams' => [
                    ['id' => 'a', 'name' => 'Time A', 'initial_elo' => 1500],
                    ['id' => 'b', 'name' => 'Time B', 'initial_elo' => 1500],
                ],
                'matches' => [
                    [
                        'id' => 1,
                        'played_at' => '2022-04-10',
                        'home_team_id' => 'a',
                        'away_team_id' => 'b',
                        'home_goals' => 2,
                        'away_goals' => 0,
                    ],
                ],
            ],
            [
                'year' => 2023,
                'teams' => [
                    ['id' => 'a', 'name' => 'Time A', 'initial_elo' => 1500],
                    ['id' => 'c', 'name' => 'Time C', 'initial_elo' => 1500],
                ],
                'matches' => [
                    [
                        'id' => 1,
                        'played_at' => '2023-04-10',
                        'home_team_id' => 'a',
                        'away_team_id' => 'c',
                        'home_goals' => 0,
                        'away_goals' => 1,
                    ],
                ],
            ],
        ];

        $result = $service->backtest(
            $seasons,
            k: 20,
            homeAdvantage: 0,
            retention: 0.75
        );

        // Duas temporadas e duas partidas avaliadas.
        $this->assertSame(2, $result['seasons_evaluated']);
        $this->assertSame(2, $result['matches_evaluated']);

        // Verifica os resultados individuais.
        $this->assertSame(
            1,
            $result['season_metrics'][2022]['matches_evaluated']
        );

        $this->assertSame(
            1,
            $result['season_metrics'][2023]['matches_evaluated']
        );

        // O Time A terminou 2022 com Elo 1510.
        // Com retenção de 75%, começa 2023 com 1507.5.
        // Portanto, sua expectativa deve ser superior a 50%.
        $expectedSecondMatch = $elo->calculateExpectedEloScore(
            1507.5,
            1500,
            0
        );

        $this->assertEqualsWithDelta(
            $expectedSecondMatch,
            $result['evaluations'][1]['expected'],
            0.000001
        );

        $this->assertGreaterThan(
            0.5,
            $result['evaluations'][1]['expected']
        );

        // Confere o MSE consolidado.
        $expectedMse = array_sum(
            array_column($result['evaluations'], 'squared_error')
        ) / 2;

        $this->assertEqualsWithDelta(
            $expectedMse,
            $result['mse'],
            0.000001
        );

        // Os dois baselines devem ser 0.25 neste cenário.
        $this->assertEqualsWithDelta(
            0.25,
            $result['baseline_mse'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            0.25,
            $result['home_baseline_mse'],
            0.000001
        );
    }
}
