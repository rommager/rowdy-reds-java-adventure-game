<?php
// Tests the engine and its games. Usage: php engine/tests/run.php
// The Java runner must be running; set JAVA_RUNNER_URL if it isn't at http://127.0.0.1:8081/run
require __DIR__ . '/../vendor/autoload.php';

use Engine\Checker;
use Engine\Game;
use Engine\HttpJavaRunner;
use Engine\JavaRunner;
use Engine\Player;
use Engine\State;
use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__, 2);
$java = new HttpJavaRunner(getenv('JAVA_RUNNER_URL') ?: 'http://127.0.0.1:8081/run');
$failed = 0;

function check(string $what, bool $ok, string $detail = ''): void
{
    global $failed;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . "\n" . ($ok || $detail === '' ? '' : "      $detail\n");
    $failed += $ok ? 0 : 1;
}

function has(string $what, string $text, string $part): void
{
    check($what, str_contains($text, $part), "expected \"$part\" in: $text");
}

/** Plays commands, saving and loading the game between them as the site does. */
function play(Game $game, JavaRunner $java, array $commands, string $tablet = '', ?State $state = null): array
{
    $text = '';
    $state = $state ? clone $state : null;
    foreach ($commands as $command) {
        $player = new Player($game, $java, $state);
        $text = $player->command($command, $tablet);
        $state = State::fromJson($player->state->toJson());
    }
    return [$text, $state];
}

/* Every game: no mistakes in its files, and its walkthrough (if it has one) finishes the game. */
foreach (glob("$root/games/*/game.yaml") as $file) {
    $id = basename(dirname($file));
    $game = Game::load("$root/games", $id);
    $problems = Checker::check($game);
    check("$id: files have no mistakes", !$problems, implode("\n      ", $problems));
    $solution = "$root/puzzles/$id/solution";
    if (is_file("$solution/walkthrough.txt")) {
        $commands = file("$solution/walkthrough.txt", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $last = array_key_last($commands);
        [, $before] = play($game, $java, array_slice($commands, 0, $last), file_get_contents("$solution/Tablet.txt"));
        [$text, $after] = play($game, $java, [$commands[$last]], file_get_contents("$solution/Tablet.txt"), $before);
        $end = $game->rooms[$after->room]['exits'] ?? [];
        check("$id: the walkthrough reaches an ending", $end === [], "ended in $after->room: $text");
        $states[$id] = $before;
    }
}

/* Tablet code that goes wrong, just before the dragon. */
$id = 'quest-of-count-castle-refactor';
$game = Game::load("$root/games", $id);
$try = fn (string $code, string $command = 'tablet.go();') => play($game, $java, [$command], $code, $states[$id]);
[$text, $state] = $try('public void go() { while (dragon.isAlive()) me.attack(dragon, sword); }');
check('a bad fight with the dragon loses', $state->room === 'limbo', "$state->room: $text");
has('compile errors give the line', $try("public void go() {\n  int x = \"a\";\n}")[0], 'line 2');
has('endless loops are stopped', $try('public void go() { while (true) { } }')[0], 'never ends');
has('endless printing is stopped', $try('public void go() { while (true) System.out.print("x"); }')[0], 'never ends');
has('exceptions give the line', $try("public void go() {\n  int[] a = {};\n  a[3] = 1;\n}")[0], 'line 3');
has('unknown methods are named', $try('public void go() { }', 'tablet.stop();')[0], 'no method stop()');
has('output is shown', $try('public void go() { System.out.println("<b>hi</b>"); }')[0], '<b>hi</b>');
$started = microtime(true);
$try('public void go() throws Exception { new ProcessBuilder("sleep", "60").inheritIO().start(); }');
check('programs left running don\'t hold up the game', microtime(true) - $started < 10);

/* The checker, on a small game with mistakes. */
$folder = sys_get_temp_dir() . '/engine-test-' . getmypid();
mkdir("$folder/bad/rooms", 0777, true);
file_put_contents("$folder/bad/game.yaml", Yaml::dump(['title' => 'Bad', 'start' => 'hall']));
file_put_contents("$folder/bad/rooms/hall.yaml", Yaml::dump([
    'name' => 'Hall', 'picture' => 'hall.jpg', 'description' => 'A hall.', 'exits' => ['north' => 'attic', 'left' => 'hall'],
    'items' => ['door' => ['blocks' => 'south', 'colour' => 'red', 'when_opened' => [['explode' => true]]]],
]));
file_put_contents("$folder/bad/rooms/far.yaml", Yaml::dump(['name' => 'Far', 'picture' => 'far.jpg', 'description' => 'Far.']));
$problems = implode("\n", Checker::check(Game::load($folder, 'bad')));
foreach (["'attic', which does not exist", "'left' is not a direction", "unknown word 'colour'", "unknown effect 'explode'",
    'no exit that way', "picture 'hall.jpg'", 'can never get to this room'] as $part) {
    has("the checker finds: $part", $problems, $part);
}
array_map('unlink', glob("$folder/bad/{*.yaml,rooms/*.yaml}", GLOB_BRACE));
array_map('rmdir', ["$folder/bad/rooms", "$folder/bad", $folder]);

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit($failed ? 1 : 0);
