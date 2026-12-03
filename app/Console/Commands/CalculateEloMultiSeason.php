<?php

namespace App\Console\Commands;

use App\Services\EloMultiSeasonService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;
use App\Support\EloSeasonDirectoryLoader;

#[Signature('elo:multi-season
    {directories* : Diretórios das temporadas em ordem crescente}
    {--k=20 : Fator de atualização do Elo}
    {--home-advantage=70 : Vantagem do mandante}
    {--retention=1 : Retenção do Elo histórico, de 0 a 1}')]
#[Description('Calcula o Elo processando várias temporadas em sequência')]
class CalculateEloMultiSeason extends Command
{
    public function handle(
        EloMultiSeasonService $service,
        EloSeasonDirectoryLoader $loader
    ): int {
        try {
            // 1. Validar parâmetros
            $k = $this->numericOption('k', true);
            $homeAdvantage = $this->numericOption('home-advantage');
            $retention = $this->numericOption('retention');

            if ($retention < 0 || $retention > 1) {
                throw new InvalidArgumentException(
                    'A retenção deve estar entre 0 e 1.'
                );
            }

            // 2. Carregar e validar as temporadas
            $seasons = $loader->load(
                $this->argument('directories')
            );

            // 4. Processar todas as temporadas
            $results = $service->calculate(
                $seasons,
                $k,
                $homeAdvantage,
                $retention
            );

        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        // 5. Exibir resumo do processamento
        $totalMatches = 0;
        $summary = [];

        foreach ($results as $year => $result) {
            $ranking = $result['ranking'];
            $leader = $ranking[0] ?? null;
            $matchCount = count($result['history']);

            $totalMatches += $matchCount;

            $summary[] = [
                $year,
                count($result['initial_teams']),
                $matchCount,
                $leader['name'] ?? 'N/A',
                isset($leader['elo'])
                    ? number_format($leader['elo'], 2, ',', '.')
                    : 'N/A',
            ];
        }

        $this->components->info(sprintf(
            'Processamento concluído: %d temporadas e %d partidas. K=%s, mando=%s, retenção=%s%%.',
            count($results),
            $totalMatches,
            $this->formatNumber($k),
            $this->formatNumber($homeAdvantage),
            $this->formatNumber($retention * 100)
        ));

        $this->table(
            ['Temporada', 'Clubes', 'Partidas', 'Líder', 'Elo'],
            $summary
        );

        // 6. Exibir ranking da última temporada
        $lastYear = array_key_last($results);
        $finalRanking = $results[$lastYear]['ranking'];

        $this->newLine();
        $this->components->info(
            "Ranking final da temporada {$lastYear}"
        );

        $this->table(
            ['Pos', 'Clube', 'Elo inicial', 'Elo final', 'Variação'],
            array_map(
                fn (array $team, int $index): array => [
                    $index + 1,
                    $team['name'],
                    number_format($team['initial_elo'], 2, ',', '.'),
                    number_format($team['elo'], 2, ',', '.'),
                    sprintf('%+.2f', $team['variation']),
                ],
                $finalRanking,
                array_keys($finalRanking)
            )
        );

        return self::SUCCESS;
    }

    private function numericOption(
        string $name,
        bool $positive = false
    ): float {
        $value = $this->option($name);

        if (!is_scalar($value) || !is_numeric((string) $value)) {
            throw new InvalidArgumentException(
                "A opção --{$name} deve ser numérica."
            );
        }

        $number = (float) $value;

        if (!is_finite($number) || ($positive && $number <= 0)) {
            throw new InvalidArgumentException(
                "A opção --{$name} possui valor inválido."
            );
        }

        return $number;
    }

    private function formatNumber(float $number): string
    {
        return rtrim(
            rtrim(number_format($number, 2, '.', ''), '0'),
            '.'
        );
    }
}
