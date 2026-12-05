<?php

namespace App\Recon\Contracts;

use App\Models\User;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;

interface ReconModule
{
    /**
     * Machine name of the module; must match the key in config/recon.php.
     * Examples: 'spotlight', 'pulse', 'source-spotlight'
     */
    public function name(): string;

    /**
     * Current module version for documentation and logging (e.g. 'v4.0').
     */
    public function version(): string;

    /**
     * Toggled via config/recon.php; modules returning false are skipped by ReconEngine.
     */
    public function isEnabled(): bool;

    /**
     * Main execution method. Reads needed data from ReconContext and always
     * returns a ReconResult without throwing exceptions.
     */
    public function run(User $user, ReconContext $context): ReconResult;
}
