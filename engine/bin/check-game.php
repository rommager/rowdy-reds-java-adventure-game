<?php
// Checks a game's files for mistakes. Usage: php engine/bin/check-game.php <game>
require __DIR__ . '/../vendor/autoload.php';

use Engine\Checker;
use Engine\Game;

$games = getenv('GAMES_FOLDER') ?: __DIR__ . '/../../games';
$id = $argv[1] ?? '';
if (!Game::exists($games, $id)) {
    fwrite(STDERR, "Usage: php check-game.php <game>, where games/<game>/game.yaml exists\n");
    exit(2);
}
try {
    $game = Game::load($games, $id);
    $problems = Checker::check($game);
} catch (Symfony\Component\Yaml\Exception\ParseException $e) {
    $problems = [$e->getMessage()];
}
echo $problems ? implode("\n", $problems) . "\n" : count($game->rooms) . " rooms, no problems found.\n";
exit($problems ? 1 : 0);
