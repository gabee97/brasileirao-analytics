<?php

namespace Tests\Unit\Services;

use App\Services\EloMultiSeasonService;
use App\Services\EloRatingService;
use App\Services\EloSeasonTransitionService;
use PHPUnit\Framework\TestCase;

class EloMultiSeasonServiceTest extends TestCase
{
    public function test_carries_elo_between_seasons(): void
    {
        $service = new EloMultiSeasonService(
            new EloRatingService(),
            new EloSeasonTransitionService()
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
                        'id' => 2,
                        'played_at' => '2023-04-10',
                        'home_team_id' => 'a',
                        'away_team_id' => 'c',
                        'home_goals' => 0,
                        'away_goals' => 1,
                    ],
                ],
            ],
        ];

        $results = $service->calculate(
            $seasons,
            k: 20,
            homeAdvantage: 0,
            retention: 0.75
        );

        // Time A venceu em 2022 e terminou com Elo 1510.
        $this->assertEqualsWithDelta(
            1510,
            $results[2022]['ranking'][0]['elo'],
            0.000001
        );

        // Em 2023, ele preserva 75% dos 10 pontos ganhos.
        $this->assertEqualsWithDelta(
            1507.5,
            $results[2023]['initial_teams'][0]['initial_elo'],
            0.000001
        );

        // Time C não participou da temporada anterior.
        $this->assertSame(
            1500.0,
            $results[2023]['initial_teams'][1]['initial_elo']
        );

        $this->assertCount(2, $results);
    }
}
