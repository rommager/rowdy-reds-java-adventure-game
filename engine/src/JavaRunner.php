<?php

namespace Engine;

/** Runs the player's tablet code. */
interface JavaRunner
{
    /**
     * @param array $request game, declarations, setup, code, method, solved, fails_on
     * @return array{status: string, output: string, detail: string} status is solved, unsolved,
     *         compile_error, no_method, error or timeout
     */
    public function run(array $request): array;
}
