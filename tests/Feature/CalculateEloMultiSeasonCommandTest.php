<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CalculateEloMultiSeasonCommandTest extends TestCase
{
    private string $temporaryDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryDirectory = sys_get_temp_dir()
            . '/elo-multi-season-' . uniqid();

        mkdir($this->temporaryDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temporaryDirectory);

        parent::tearDown();
    }

    public function test_it_processes_multiple_complete_seasons(): void
    {
        $season2022 = $this->createSeason(2022);
        $season2023 = $this->createSeason(2023);

        $this->artisan('elo:multi-season', [
            'directories' => [$season2022, $season2023],
            '--k' => 20,
            '--home-advantage' => 0,
            '--retention' => 0.75,
        ])
            ->expectsOutputToContain(
                'Processamento concluído: 2 temporadas e 2 partidas.'
            )
            ->expectsOutputToContain(
                'Ranking final da temporada 2023'
            )
            ->assertExitCode(0);
    }

    public function test_it_rejects_incomplete_season(): void
    {
        $directory = $this->createSeason(
            2022,
            complete: false
        );

        $this->artisan('elo:multi-season', [
            'directories' => [$directory],
        ])
            ->expectsOutputToContain(
                'A temporada 2022 não está completa ou possui erros.'
            )
            ->assertExitCode(1);
    }

    public function test_it_rejects_missing_directory(): void
    {
        $directory = $this->temporaryDirectory . '/inexistente';

        $this->artisan('elo:multi-season', [
            'directories' => [$directory],
        ])
            ->expectsOutputToContain(
                'Relatório não encontrado:'
            )
            ->assertExitCode(1);
    }

    private function createSeason(
        int $year,
        bool $complete = true,
        array $errors = [],
        ?int $matchSeason = null
    ): string {
        $directory = $this->temporaryDirectory . '/' . $year;

        mkdir($directory, 0777, true);

        $teams = [
            [
                'id' => 'time_a',
                'name' => 'Time A',
                'initial_elo' => 1500,
            ],
            [
                'id' => 'time_b',
                'name' => 'Time B',
                'initial_elo' => 1500,
            ],
        ];

        $matches = [
            [
                'id' => $year * 1000 + 1,
                'season' => $matchSeason ?? $year,
                'played_at' => "{$year}-04-10",
                'home_team_id' => 'time_a',
                'away_team_id' => 'time_b',
                'home_goals' => 2,
                'away_goals' => 0,
            ],
        ];

        $report = [
            'season' => $year,
            'complete' => $complete,
            'errors' => $errors,
        ];

        file_put_contents(
            $directory . '/teams.json',
            json_encode($teams, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        );

        file_put_contents(
            $directory . '/matches.json',
            json_encode($matches, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        );

        file_put_contents(
            $directory . '/report.json',
            json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        );

        return $directory;
    }

    public function test_it_rejects_matches_from_another_season(): void
    {
        $directory = $this->createSeason(
            2023,
            matchSeason: 2022
        );

        $this->artisan('elo:multi-season', [
            'directories' => [$directory],
        ])
            ->expectsOutputToContain(
                'A partida na posição 0 pertence à temporada 2022, mas o relatório informa 2023.'
            )
            ->assertExitCode(1);
    }

}
