<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Privacy\Application\Compliance\ControlsMatrix;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints docs/security/controls-matrix.md (ADR 037 item 29). `make compliance` writes it; `--check` fails CI
 * when a control has no evidence or the committed file is stale.
 */
final class ControlsMatrixCommand extends Command
{
    protected $signature = 'compliance:controls-matrix {--check : Fail on gaps or a stale committed file} {--root= : The repository root (default: the parent of the backend)}';

    protected $description = 'Generate the controls matrix from 03, the control:<ID> test groups and the manual evidence.';

    public function handle(): int
    {
        $root = $this->root();
        $matrix = new ControlsMatrix($root);
        $rendered = $matrix->render();
        if (! $this->option('check')) {
            $this->output->write($rendered, false, OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        }
        $failed = false;
        foreach ($matrix->gaps as $gap) {
            $this->error($gap);
            $failed = true;
        }
        if (@file_get_contents($root.'/docs/security/controls-matrix.md') !== $rendered) {
            $this->error('docs/security/controls-matrix.md is stale. Run `make compliance` and commit it.');
            $failed = true;
        }
        if (! $failed) {
            $this->info('Controls matrix is complete and current.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function root(): string
    {
        $root = $this->option('root');

        return is_string($root) && $root !== '' ? rtrim($root, '/') : dirname(base_path());
    }
}
