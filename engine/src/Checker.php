<?php

namespace Engine;

/** Finds mistakes in a game's files and says which file each one is in. */
final class Checker
{
    private const DIRECTIONS = ['up', 'down', 'north', 'south', 'east', 'west'];
    private const GAME_WORDS = ['title', 'goal', 'start', 'dark_picture', 'player_can_create'];
    private const ROOM_WORDS = ['name', 'picture', 'description', 'exits', 'items', 'dark', 'tablet_puzzle', 'when_all_open'];
    private const STATE_WORDS = ['description', 'when_inspected'];
    private const ITEM_WORDS = [
        'description', 'plural', 'takeable', 'hidden', 'key', 'wearable', 'slots', 'tablet', 'windable_light',
        'blocks', 'blocked_message', 'leads_nowhere', 'lock', 'locked', 'contains', 'accepts', 'states',
        'when_taken', 'when_opened', 'when_filled', 'when_inspected',
    ];
    private const PUZZLE_WORDS = ['needs', 'objects', 'solved_when', 'fails_on', 'when_solved', 'when_not_solved'];
    private const OBJECT_WORDS = ['if_holding', 'class', 'with', 'type', 'from', 'value', 'same_as'];
    private const RULE_WORDS = ['items', 'progress', 'then'];

    private array $problems = [];
    private array $classes = [];
    private array $itemNames = [];
    private string $file = '';

    private function __construct(private Game $game)
    {
    }

    /** @return string[] one line per problem */
    public static function check(Game $game): array
    {
        $checker = new self($game);
        $checker->checkGame();
        return $checker->problems;
    }

    private function problem(string $text): void
    {
        $this->problems[] = "$this->file: $text";
    }

    private function words(mixed $map, array $allowed, string $where = ''): bool
    {
        if (!is_array($map)) {
            $this->problem("{$where}should be a list of words and values");
            return false;
        }
        foreach (array_diff(array_keys($map), $allowed) as $word) {
            $this->problem("{$where}unknown word '$word'");
        }
        return true;
    }

    private function checkGame(): void
    {
        $this->file = 'game.yaml';
        $settings = $this->game->settings;
        $this->words($settings, self::GAME_WORDS);
        foreach (['title', 'start'] as $word) {
            if (empty($settings[$word])) {
                $this->problem("needs a $word");
            }
        }
        $this->room($settings['start'] ?? '', 'start');
        if (isset($settings['dark_picture'])) {
            $this->picture($settings['dark_picture'], '');
        }
        $this->readJar();
        $this->itemNames = array_column($this->game->items, 'name');
        foreach ($this->game->rooms as $id => $room) {
            $this->file = "rooms/$id.yaml";
            $this->checkRoom($id, $room);
        }
        $conflicts = [];
        $this->game->javaObjects($conflicts);
        foreach ($conflicts as [$roomId, $name, $type, $other]) {
            $this->file = "rooms/$roomId.yaml";
            $this->problem("puzzle object $name is a $type here, but a $other in another room");
        }
        $this->checkReachable();
    }

    private function readJar(): void
    {
        $uses = array_filter($this->game->rooms, fn ($room) => isset($room['tablet_puzzle']));
        $jar = $this->game->folder . '/puzzles.jar';
        if (!$uses) {
            return;
        }
        if (!is_file($jar)) {
            $this->problem('puzzles.jar is missing, but some rooms have a tablet_puzzle');
            return;
        }
        // File names are stored as plain text in a JAR, so no ZIP extension is needed.
        preg_match_all('#puzzles/(\w+)\.class#', file_get_contents($jar), $m);
        $this->classes = array_unique($m[1]);
    }

    private function room(string $id, string $where): void
    {
        if (!isset($this->game->rooms[$id])) {
            $this->problem("$where leads to room '$id', which does not exist");
        }
    }

    private function picture(string $file, string $where): void
    {
        if (!is_file("{$this->game->folder}/images/$file")) {
            $this->problem("{$where}picture '$file' is not in images/");
        }
    }

    private function checkRoom(string $id, array $room): void
    {
        $this->words($room, self::ROOM_WORDS);
        foreach (['name', 'description', 'picture'] as $word) {
            if (empty($room[$word])) {
                $this->problem("needs a $word");
            }
        }
        if (isset($room['picture'])) {
            $this->picture($room['picture'], '');
        }
        foreach ($room['exits'] ?? [] as $direction => $to) {
            $this->direction($direction, "exit $direction");
            $this->room($to, "exit $direction");
        }
        foreach ($this->game->items as $itemId => $item) {
            if (str_starts_with($itemId, "$id/")) {
                $this->checkItem($id, $item);
            }
        }
        if (isset($room['tablet_puzzle'])) {
            $this->checkPuzzle($id, $room['tablet_puzzle']);
        }
        if (isset($room['when_all_open']) && $this->words($room['when_all_open'], self::RULE_WORDS, 'when_all_open: ')) {
            foreach ($room['when_all_open']['items'] ?? [] as $name) {
                $this->itemInRoom($id, $name, 'when_all_open: ');
            }
            $this->effects($id, $room['when_all_open']['then'] ?? [], 'when_all_open: ');
        }
    }

    private function direction(mixed $direction, string $where): void
    {
        if (!in_array($direction, self::DIRECTIONS, true)) {
            $this->problem("$where: '$direction' is not a direction");
        }
    }

    private function itemInRoom(string $roomId, string $name, string $where): void
    {
        if (!isset($this->game->items["$roomId/$name"])) {
            $this->problem("{$where}there is no item '$name' in this room");
        }
    }

    private function itemAnywhere(string $name, string $where): void
    {
        if (!in_array($name, $this->itemNames, true)) {
            $this->problem("{$where}no room has an item '$name'");
        }
    }

    private function checkItem(string $roomId, array $item): void
    {
        $where = "item {$item['name']}: ";
        $this->words(array_diff_key($item, ['name' => 1, 'place' => 1]), self::ITEM_WORDS, $where);
        if (!preg_match('/^[A-Za-z_$][\w$]*$/', $item['name'])) {
            $this->problem("{$where}the name must be a Java variable name, without spaces");
        }
        if (isset($item['blocks'])) {
            $this->direction($item['blocks'], "{$where}blocks");
            $hasExit = isset($this->game->rooms[$roomId]['exits'][$item['blocks']]);
            if (!$hasExit && empty($item['leads_nowhere'])) {
                $this->problem("{$where}blocks {$item['blocks']}, but there is no exit that way (if that's on purpose, add leads_nowhere: true)");
            }
        }
        foreach ($item['accepts'] ?? [] as $name) {
            $this->itemAnywhere($name, $where);
        }
        foreach ($item['states'] ?? [] as $state => $changes) {
            if ($this->words($changes, self::STATE_WORDS, "{$where}state $state: ")) {
                $this->effects($roomId, $changes['when_inspected'] ?? [], "{$where}state $state: ");
            }
        }
        foreach (['when_taken', 'when_opened', 'when_filled', 'when_inspected'] as $word) {
            $this->effects($roomId, $item[$word] ?? [], "$where$word: ");
        }
    }

    private function effects(string $roomId, mixed $effects, string $where): void
    {
        if (!is_array($effects) || !array_is_list($effects)) {
            $this->problem("{$where}should be a list, with a - before each line");
            return;
        }
        foreach ($effects as $effect) {
            if (!is_array($effect)) {
                $this->problem("{$where}'$effect' should be an effect, such as  say: $effect");
                continue;
            }
            foreach ($effect as $what => $value) {
                match ($what) {
                    'say' => null,
                    'picture' => $this->picture($value, $where),
                    'open', 'unblock', 'reveal' => $this->itemInRoom($roomId, $value, $where),
                    'remove' => $this->itemAnywhere($value, $where),
                    'move_player' => $this->room($value, $where . 'move_player'),
                    'connect' => $this->connect($value, $where),
                    'set_state' => $this->setState($roomId, $value, $where),
                    default => $this->problem("{$where}unknown effect '$what'"),
                };
            }
        }
    }

    private function connect(array $exits, string $where): void
    {
        foreach ($exits as $direction => $to) {
            $this->direction($direction, "{$where}connect");
            $this->room($to, "{$where}connect $direction");
        }
    }

    private function setState(string $roomId, array $states, string $where): void
    {
        foreach ($states as $name => $state) {
            $this->itemInRoom($roomId, $name, $where);
            if (!isset($this->game->items["$roomId/$name"]['states'][$state])) {
                $this->problem("{$where}item $name has no state '$state'");
            }
        }
    }

    private function checkPuzzle(string $roomId, mixed $puzzle): void
    {
        if (!$this->words($puzzle, self::PUZZLE_WORDS, 'tablet_puzzle: ')) {
            return;
        }
        foreach ($puzzle['needs'] ?? [] as $need) {
            if (!isset($need['holding'], $need['otherwise'])) {
                $this->problem('tablet_puzzle: each need has  holding:  and  otherwise:');
            } else {
                $this->itemAnywhere($need['holding'], 'tablet_puzzle: needs: ');
            }
        }
        $objects = $puzzle['objects'] ?? [];
        foreach ($objects as $name => $object) {
            $choices = array_is_list($object) ? $object : [$object];
            foreach ($choices as $choice) {
                $where = "puzzle object $name: ";
                if (!$this->words($choice, self::OBJECT_WORDS, $where)) {
                    continue;
                }
                if (isset($choice['if_holding'])) {
                    $this->itemAnywhere($choice['if_holding'], $where);
                }
                if (isset($choice['same_as']) && !isset($objects[$choice['same_as']])) {
                    $this->problem("{$where}there is no object '{$choice['same_as']}'");
                }
                if (!isset($choice['class']) && !isset($choice['type']) && !isset($choice['same_as'])) {
                    $this->problem("{$where}needs a class or a type");
                }
                $class = $choice['class'] ?? rtrim($choice['type'] ?? '', '[]');
                if (preg_match('/^[A-Z]/', $class) && $class !== 'String' && !in_array($class, $this->classes, true)) {
                    $this->problem("{$where}class $class is not in puzzles.jar");
                }
                foreach ($choice['with'] ?? [] as $argument) {
                    if (is_string($argument) && str_starts_with($argument, '$') && !isset($objects[substr($argument, 1)])) {
                        $this->problem("{$where}there is no object '$argument'");
                    }
                }
                if (isset($choice['from'])) {
                    $this->question($choice['from'], $objects, "{$where}from");
                }
            }
        }
        $this->question($puzzle['solved_when'] ?? '', $objects, 'tablet_puzzle: solved_when');
        foreach (['when_solved', 'when_not_solved'] as $word) {
            $this->effects($roomId, $puzzle[$word] ?? [], "tablet_puzzle: $word: ");
        }
    }

    private function question(string $text, array $objects, string $where): void
    {
        $question = Tablet::question($text);
        if (!$question) {
            $this->problem("$where should be object.method, such as safe.isOpen");
        } elseif (!isset($objects[strstr($question[1], '.', true)])) {
            $this->problem("$where uses an object that the puzzle doesn't have");
        }
    }

    /** Every room should be somewhere the player can get to. */
    private function checkReachable(): void
    {
        $seen = [];
        $next = [$this->game->settings['start'] ?? ''];
        while ($next) {
            $id = array_pop($next);
            if (isset($seen[$id]) || !isset($this->game->rooms[$id])) {
                continue;
            }
            $seen[$id] = true;
            $room = $this->game->rooms[$id];
            array_push($next, ...array_values($room['exits'] ?? []));
            array_walk_recursive($room, function ($value, $key) use (&$next) {
                if ($key === 'move_player' || in_array($key, self::DIRECTIONS, true)) {
                    $next[] = (string) $value;
                }
            });
        }
        foreach (array_diff_key($this->game->rooms, $seen) as $id => $room) {
            $this->file = "rooms/$id.yaml";
            $this->problem('the player can never get to this room');
        }
    }
}
