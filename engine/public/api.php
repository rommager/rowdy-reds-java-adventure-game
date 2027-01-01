<?php
// GET  api.php?game=<game>                          the game as it stands
// POST api.php {"game", "command", "tabletCode"}    play one command
require __DIR__ . '/../vendor/autoload.php';

use Engine\Game;
use Engine\HttpJavaRunner;
use Engine\Player;
use Engine\State;

ini_set('display_errors', '0');
header('Content-Type: application/json');
header('Cache-Control: no-store');

function answer(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$input = $isPost ? json_decode(file_get_contents('php://input', length: 200000), true) : $_GET;
$id = is_string($input['game'] ?? null) ? $input['game'] : '';
$games = getenv('GAMES_FOLDER') ?: __DIR__ . '/../../games';
if (!Game::exists($games, $id)) {
    answer(['error' => 'There is no such game.'], 404);
}

// Its own cookie, so it can't mix with the classic game's session.
session_name('engine_session');
session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

try {
    $saved = $_SESSION[$id] ?? null;
    $game = Game::load($games, $id);
    $java = new HttpJavaRunner(getenv('JAVA_RUNNER_URL') ?: 'http://java-runner:8081/run');
    $player = new Player($game, $java, $saved ? State::fromJson($saved) : null);
    if ($isPost) {
        $player->command(
            substr((string) ($input['command'] ?? ''), 0, 1000),
            substr((string) ($input['tabletCode'] ?? ''), 0, 50000)
        );
    }
    $view = $player->view();
    $_SESSION[$id] = $player->state->toJson();
    answer($view);
} catch (Throwable $e) {
    error_log((string) $e);
    answer(['error' => 'The game had a problem with that command. Your progress is still saved.'], 500);
}
