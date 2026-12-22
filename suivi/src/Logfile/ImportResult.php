<?php

declare(strict_types=1);

namespace App\Logfile;

final readonly class ImportResult
{
    public function __construct(
        public string $name,
        public int $rows,
        public bool $unchanged,
    ) {
    }

    public function describe(): string
    {
        return \sprintf('%s : %d lignes%s', $this->name, $this->rows, $this->unchanged ? ', inchangé' : '');
    }
}
