<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CalculateEloMultiSeasonBacktestCommandTest extends TestCase
{
    private string $temporaryDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryDirectory = sys_get_temp_dir()
            . '/elo-backtest-' . uniqid();

        mkdir($this->temporaryDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temporaryDirectory);

        parent::tearDown();
    }

    public function test_it_backtests_multiple_seasons(): void
    {
        $season2022 = $this->createSeason(2022);
        $season2023 = $this->createSeason(2023);

        $this->artisan('elo:multi-season-backtest', [
            'directories' => [$season2022, $season2023],
            '--k' => 20,
            '--home-advantage' => 0,
            '--retention' => 0.75,
        ])
            ->expectsOutputToContain(
                'Backtest multitemporada concluído!'
            )
            ->expectsOutputToContain('Resultado geral')
            ->assertExitCode(0);
    }

    public function test_it_rejects_invalid_retention(): void
    {
        $this->artisan('elo:multi-season-backtest', [
            'directories' => [$this->temporaryDirectory],
            '--retention' => 1.5,
        ])
            ->expectsOutputToContain(
                'A retenção deve estar entre 0 e 1.'
            )
            ->assertExitCode(1);
    }

    public function test_it_rejects_incomplete_seasons(): void
    {
        $directory = $this->createSeason(
            2022,
            complete: false
        );

        $this->artisan('elo:multi-season-backtest', [
            'directories' => [$directory],
        ])
            ->expectsOutputToContain(
                'A temporada 2022 não está completa ou possui erros.'
            )
            ->assertExitCode(1);
    }

    private function createSeason(
        int $year,
        bool $complete = true
    ): string {
        $directory = $this->temporaryDirectory . '/' . $year;

        mkdir($directory, 0777, true);

        $teams = [
            ['id' => 'a', 'name' => 'Time A', 'initial_elo' => 1500],
            ['id' => 'b', 'name' => 'Time B', 'initial_elo' => 1500],
        ];

        $matches = [
            [
                'id' => 1,
                'season' => $year,
                'played_at' => "{$year}-04-10",
                'home_team_id' => 'a',
                'away_team_id' => 'b',
                'home_goals' => 2,
                'away_goals' => 1,
            ],
        ];

        $report = [
            'season' => $year,
            'complete' => $complete,
            'errors' => [],
        ];

        file_put_contents(
            $directory . '/teams.json',
            json_encode($teams, JSON_THROW_ON_ERROR)
        );

        file_put_contents(
            $directory . '/matches.json',
            json_encode($matches, JSON_THROW_ON_ERROR)
        );

        file_put_contents(
            $directory . '/report.json',
            json_encode($report, JSON_THROW_ON_ERROR)
        );

        return $directory;
    }
}
