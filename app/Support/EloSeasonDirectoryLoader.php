<?php

namespace App\Support;

use InvalidArgumentException;
use JsonException;

class EloSeasonDirectoryLoader
{
    public function __construct(
        private readonly JsonArrayFileReader $reader
    ) {}

    public function load(array $directories): array
    {
        if ($directories === []) {
            throw new InvalidArgumentException(
                'Informe pelo menos um diretório de temporada.'
            );
        }

        $seasons = [];

        foreach ($directories as $directory) {
            if (!is_string($directory) || trim($directory) === '') {
                throw new InvalidArgumentException(
                    'Diretório de temporada inválido.'
                );
            }

            $directory = rtrim($directory, DIRECTORY_SEPARATOR);

            $reportPath = $directory
                . DIRECTORY_SEPARATOR . 'report.json';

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

            $teams = $this->reader->read(
                $directory . DIRECTORY_SEPARATOR . 'teams.json',
                "equipes de {$year}"
            );

            $matches = $this->reader->read(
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

        return $seasons;
    }
}
