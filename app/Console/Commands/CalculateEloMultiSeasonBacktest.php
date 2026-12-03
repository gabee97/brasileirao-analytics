<?php

namespace App\Console\Commands;

use App\Services\EloMultiSeasonBacktestService;
use App\Support\EloSeasonDirectoryLoader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

#[Signature('elo:multi-season-backtest
    {directories* : Diretórios das temporadas em ordem crescente}
    {--k=20 : Fator de atualização do Elo}
    {--home-advantage=70 : Vantagem do mandante}
    {--retention=1 : Retenção do Elo histórico, de 0 a 1}')]
#[Description('Avalia o Elo em múltiplas temporadas históricas')]
class CalculateEloMultiSeasonBacktest extends Command
{
    public function handle(
        EloMultiSeasonBacktestService $service,
        EloSeasonDirectoryLoader $loader
    ): int {
        try {
            // 1. Validar parâmetros.
            $k = $this->numericOption('k', true);
            $homeAdvantage = $this->numericOption('home-advantage');
            $retention = $this->numericOption('retention');

            if ($retention < 0 || $retention > 1) {
                throw new InvalidArgumentException(
                    'A retenção deve estar entre 0 e 1.'
                );
            }

            // 2. Carregar os dados históricos.
            $seasons = $loader->load(
                $this->argument('directories')
            );

            // 3. Executar o backtest multitemporada.
            $result = $service->backtest(
                $seasons,
                $k,
                $homeAdvantage,
                $retention
            );
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        // 4. Exibir os indicadores por temporada.
        $rows = [];

        foreach ($result['season_metrics'] as $year => $metrics) {
            $rows[] = [
                $year,
                $metrics['matches_evaluated'],
                $this->formatMse($metrics['mse']),
                $this->formatMse($metrics['baseline_mse']),
                $this->formatMse($metrics['home_baseline_mse']),
            ];
        }

        $this->components->info(
            'Backtest multitemporada concluído!'
        );

        $this->table(
            [
                'Temporada',
                'Partidas',
                'MSE Elo',
                'Baseline',
                'Baseline mando',
            ],
            $rows
        );

        // 5. Exibir os resultados consolidados.
        $this->newLine();

        $this->components->info('Resultado geral');

        $this->table(
            ['Indicador', 'Resultado'],
            [
                [
                    'Temporadas avaliadas',
                    $result['seasons_evaluated'],
                ],
                [
                    'Partidas avaliadas',
                    $result['matches_evaluated'],
                ],
                ['K', $k],
                ['Vantagem de mando', $homeAdvantage],
                ['Retenção histórica', ($retention * 100) . '%'],
                [
                    'MSE Elo',
                    $this->formatMse($result['mse']),
                ],
                [
                    'MSE baseline',
                    $this->formatMse($result['baseline_mse']),
                ],
                [
                    'MSE baseline (mando)',
                    $this->formatMse($result['home_baseline_mse']),
                ],
            ]
        );

        $this->line(
            'Quanto menor o MSE, melhor o desempenho preditivo.'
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

    private function formatMse(float $value): string
    {
        return number_format($value, 6, ',', '.');
    }
}
