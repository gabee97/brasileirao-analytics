<?php

namespace App\Console\Commands;

use App\Services\EloMultiSeasonService;
use App\Support\JsonArrayFileReader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;
use Throwable;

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
        JsonArrayFileReader $reader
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

            // 2. Recuperar diretórios informados
            $directories = $this->argument('directories');

            if (!is_array($directories) || $directories === []) {
                throw new InvalidArgumentException(
                    'Informe pelo menos um diretório de temporada.'
                );
            }

            $seasons = [];

            // 3. Carregar os dados de cada temporada
            foreach ($directories as $directory) {
                if (!is_string($directory) || trim($directory) === '') {
                    throw new InvalidArgumentException(
                        'Diretório de temporada inválido.'
                    );
                }

                $directory = rtrim($directory, DIRECTORY_SEPARATOR);

                // O relatório identifica a temporada.
                $reportPath = $directory . DIRECTORY_SEPARATOR . 'report.json';

                if (!is_file($reportPath) || !is_readable($reportPath)) {
                    throw new InvalidArgumentException(
                        "Relatório não encontrado: {$reportPath}"
                    );
                }

                try {
                    $report = json_decode(
                        (string) file_get_contents($reportPath),
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );
                } catch (JsonException $exception) {
                    throw new InvalidArgumentException(
                        "Relatório inválido: {$reportPath}",
                        0,
                        $exception
                    );
                }

                if (
                    !is_array($report)
                    || !isset($report['season'])
                    || !is_int($report['season'])
                ) {
                    throw new InvalidArgumentException(
                        "Relatório sem temporada válida: {$reportPath}"
                    );
                }

                if (
                    ($report['complete'] ?? false) !== true
                    || !empty($report['errors'])
                ) {
                    throw new InvalidArgumentException(
                        "A temporada {$report['season']} não está completa ou possui erros."
                    );
                }

                $year = $report['season'];

                $teams = $reader->read(
                    $directory . DIRECTORY_SEPARATOR . 'teams.json',
                    "equipes de {$year}"
                );

                $matches = $reader->read(
                    $directory . DIRECTORY_SEPARATOR . 'matches.json',
                    "partidas de {$year}"
                );

                foreach ($matches as $index => $match) {
                    if (
                        !is_array($match)
                        || !isset($match['season'])
                        || !is_int($match['season'])
                    ) {
                        throw new InvalidArgumentException(
                            "Partida na posição {$index} da temporada {$year} possui campo season inválido."
                        );
                    }

                    if ($match['season'] !== $year) {
                        throw new InvalidArgumentException(
                            "A partida na posição {$index} pertence à temporada {$match['season']}, mas o relatório informa {$year}."
                        );
                    }
                }

                $seasons[] = [
                    'year' => $year,
                    'teams' => $teams,
                    'matches' => $matches,
                ];
            }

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
