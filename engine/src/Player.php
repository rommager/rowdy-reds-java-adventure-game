<?php

namespace Engine;

/** Plays a game: takes one command at a time and changes the state. */
final class Player
{
    private const DIRECTIONS = ['u' => 'up', 'w' => 'west', 'n' => 'north', 'e' => 'east', 's' => 'south', 'd' => 'down'];
    private const OPPOSITES = ['up' => 'down', 'down' => 'up', 'west' => 'east', 'east' => 'west', 'north' => 'south', 'south' => 'north'];
    private const HANDS = ['leftHand', 'rightHand'];
    private const MAX_CONSOLE = 200000;
    /** A variable name, hand or backpack slot, with or without "me." */
    private const REF = '((?:me\s*\.\s*)?[A-Za-z_$][\w$]*(?:\[\d+\])?)';

    public State $state;
    /** What the current command says. */
    private array $output = [];

    public function __construct(private Game $game, private JavaRunner $java, ?State $state = null)
    {
        $this->state = $state && isset($game->rooms[$state->room]) ? $state : $this->newState();
    }

    private function newState(): State
    {
        $this->state = new State($this->game->settings['start']);
        $this->state->console = $this->lookAround();
        return $this->state;
    }

    /* ---- Commands ---- */

    public function command(string $command, string $tabletCode): string
    {
        $command = trim($command);
        $this->state->tabletCode = $tabletCode;
        if ($command === '') {
            return '';
        }
        if (preg_match('/^(reset|restart)$/i', $command)) {
            $this->newState();
            $this->state->commands[] = $command;
            return $this->state->console;
        }
        $this->output = [];
        $this->run($command);
        $output = '';
        foreach ($this->output as $text) {
            $output .= ($output === '' || str_ends_with($output, "\n") || str_starts_with($text, "\n") ? '' : '  ') . $text;
        }
        $output = trim($output);
        $this->state->commands[] = $command;
        $console = $this->state->console . "\n> $command\n$output";
        $this->state->console = strlen($console) > self::MAX_CONSOLE
            ? mb_strcut($console, strlen($console) - self::MAX_CONSOLE)
            : $console;
        return $output;
    }

    private function say(string $text): void
    {
        $this->output[] = $text;
    }

    private function run(string $command): void
    {
        $ref = self::REF;
        $args = '\(\s*' . $ref . '\s*\)\s*;';
        $match = fn (string $pattern) => preg_match($pattern, $command, $m) ? $m : null;

        if ($m = $match('/^(north|south|east|west|up|down|n|s|e|w|u|d)$/i') ?? $match('/^(?:me\s*\.\s*)?move(Up|Down|North|South|East|West)\s*\(\s*\)\s*;$/')) {
            $this->state->moves++;
            $this->move(self::direction($m[1]));
        } elseif ($match('/^(exit|System\.exit\(\s*\d+\s*\)\s*;)$/i')) {
            $this->state->isExiting = true;
            $this->say("Thank you for playing!\nWelcome back!");
        } elseif ($match('/^(manual|man)$/i')) {
            $this->state->showManual = true;
            $this->say('The user manual opens and you can read how to play.');
        } elseif ($match('/^(help|\?)$/i')) {
            $this->say($this->help());
        } elseif ($match('/^(inspect|look)(\s+room)?$/i')) {
            $this->say($this->lookAround());
        } elseif ($m = $match("/^(?:me\\s*\\.\\s*)?inspect\\s*$args$/") ?? $match("/^System\\s*\\.\\s*out\\s*\\.\\s*print(?:ln)?\\s*$args$/") ?? $match('/^(?:read|look at|inspect|look)\s+(\S.*)$/i')) {
            $this->inspect($m[1]);
        } elseif ($m = $match("/^$ref\\s*=\\s*new\\s+(\\w+)\\s*\\((.*)\\)\\s*;$/")) {
            $this->create($m[1], $m[2], trim($m[3]));
        } elseif ($m = $match("/^$ref\\s*=\\s*$ref\\s*;$/")) {
            $this->assign($m[1], $m[2]);
        } elseif ($m = $match("/^(?:me\\s*\\.\\s*)?equip\\s*$args$/")) {
            $this->equip($m[1]);
        } elseif ($m = $match("/^$ref\\s*\\.\\s*(lock|unlock)\\s*$args$/")) {
            $this->turnKey($m[1], $m[2], $m[3]);
        } elseif ($m = $match("/^$ref\\s*\\.\\s*(open|close|wind)\\s*\\(\\s*\\)\\s*;$/")) {
            $this->callItem($m[1], $m[2]);
        } elseif ($m = $match('/^tablet\s*\.\s*([A-Za-z_$][\w$]*)\s*\((.*)\)\s*;$/')) {
            $this->runTablet($m[1], trim($m[2]));
        } else {
            $this->say($this->hint($command));
        }
    }

    private function hint(string $command): string
    {
        $hints = [
            'open' => 'In order to open something, you might try item.open();',
            'close' => 'In order to close something, you might try item.close();',
            'unlock' => 'In order to unlock something, you might try item.unlock(key);',
            'lock' => 'In order to lock something, you might try item.lock(key);',
            '=' => 'In order to assign something, you might try target = item; For example, me.leftHand = item; or anyContainer = anyItem;',
            'move' => 'In order to navigate, you might try the commands up, west, north, east, south, down.',
            'equip' => 'In order to equip an item, you might try equip(item); or me.equip(item);',
            'tablet' => 'In order to run a method you wrote on the tablet, you might try tablet.yourMethod();',
        ];
        foreach ($hints as $word => $hint) {
            if (stripos($command, $word) !== false) {
                return $hint;
            }
        }
        return 'I do not understand.';
    }

    private function help(): string
    {
        $goal = isset($this->game->settings['goal']) ? "Goal: {$this->game->settings['goal']}\n\n" : '';
        return $this->game->title() . "\n\n$goal" . <<<'TEXT'
            User interface commands:
              ?     | help            - Display this help screen
              man   | manual          - Display the user manual
              reset | restart         - Restart the game
              exit  | System.exit(0); - Exit the game

            Navigation commands:
              u | up    | moveUp();    | me.moveUp();    - Navigate up
              w | west  | moveWest();  | me.moveWest();  - Navigate west
              n | north | moveNorth(); | me.moveNorth(); - Navigate north
              s | south | moveSouth(); | me.moveSouth(); - Navigate south
              e | east  | moveEast();  | me.moveEast();  - Navigate east
              d | down  | moveDown();  | me.moveDown();  - Navigate down

            Game commands:
              target = item;                - Assign an item to a target container
              inspect [room]|item|direction - Inspect the room, an item, or a direction
              equip(item);                  - Wear or equip an item
              item.open();                  - Open an item
              item.close();                 - Close an item
              item.unlock(key|hand);        - Unlock an item with a key
              item.lock(key|hand);          - Lock an item with a key
              target = new ClassName("");   - Create an object, if the game allows it
              tablet.yourMethod();          - Run a method you wrote on the tablet

            Player items:
              leftHand                      - Player's left hand
              rightHand                     - Player's right hand
              backpack[0]                   - A slot in the player's backpack, if equipped
            TEXT;
    }

    /* ---- Moving and looking ---- */

    private static function direction(string $text): ?string
    {
        $text = strtolower($text);
        return self::DIRECTIONS[$text] ?? (in_array($text, self::DIRECTIONS, true) ? $text : null);
    }

    private function room(): array
    {
        return $this->game->rooms[$this->state->room];
    }

    /** Direction => room id, in the order they are listed to the player. */
    public function exits(): array
    {
        $exits = ($this->state->exits[$this->state->room] ?? []) + ($this->room()['exits'] ?? []);
        $ordered = [];
        foreach (self::DIRECTIONS as $direction) {
            if (isset($exits[$direction])) {
                $ordered[$direction] = $exits[$direction];
            }
        }
        return $ordered;
    }

    private function isDark(): bool
    {
        return !empty($this->room()['dark']) && !$this->state->light;
    }

    private function move(string $direction): void
    {
        $to = $this->exits()[$direction] ?? null;
        if ($to && $this->isDark() && $to !== $this->state->lastRoom) {
            $this->say('The room is too dark to see where you are going.');
            return;
        }
        foreach ($this->contents("room:{$this->state->room}") as $id) {
            $item = $this->item($id);
            if (($item['blocks'] ?? null) === $direction && !in_array($id, $this->state->unblocked, true)) {
                $this->say($item['blocked_message'] ?? "There is a {$item['name']} blocking your path to the $direction. You might try to open it first.");
                return;
            }
        }
        if (!$to) {
            $this->say($this->wonder($direction));
            return;
        }
        $this->goTo($to);
        $this->say($this->lookAround());
    }

    private function wonder(string $direction): string
    {
        return match ($direction) {
            'up' => 'You wonder what is above you.',
            'down' => 'You wonder what is below you.',
            default => "You wonder what is to your $direction.",
        };
    }

    private function goTo(string $room): void
    {
        if ($this->state->light) {
            array_unshift($this->output, "The {$this->item($this->state->light)['name']} went out.");
            $this->state->light = null;
        }
        $this->state->lastRoom = $this->state->room;
        $this->state->room = $room;
    }

    private function lookAround(): string
    {
        if ($this->isDark()) {
            return "The room is so dark you can't see anything.";
        }
        $text = rtrim($this->room()['description'] ?? '') . $this->listItems("room:{$this->state->room}", 'You see here');
        $exits = array_keys($this->exits());
        if ($exits) {
            $text .= (count($exits) === 1 ? '  The obvious exit is ' : '  The obvious exits are ') . English::join($exits) . '.';
        }
        return $text;
    }

    private function named(string $id): string
    {
        $item = $this->item($id);
        return empty($item['plural']) ? English::a($item['name']) : $item['name'];
    }

    private function listItems(string $place, string $intro): string
    {
        $names = array_map($this->named(...), $this->contents($place));
        return $names ? "  $intro " . English::join($names) . '.' : '';
    }

    public function view(): array
    {
        $state = $this->state;
        $name = fn (string $place) => ($id = $this->contents($place)[0] ?? null) ? $this->item($id)['name'] : '';
        $picture = $this->isDark()
            ? ($this->game->settings['dark_picture'] ?? '')
            : ($state->pictures[$state->room] ?? $this->room()['picture'] ?? '');
        $worn = $this->contents('worn');
        $view = [
            'gameName' => $this->game->title(),
            'roomName' => $this->room()['name'],
            'obviousDirections' => array_map(fn ($direction) => strtoupper($direction[0]), array_keys($this->exits())),
            'imageUrl' => $picture === '' ? '' : "images/{$this->game->id}/" . rawurlencode($picture),
            'consoleHistory' => $state->console,
            'commandHistory' => $state->commands,
            'player' => [
                'leftHand' => $name('leftHand'),
                'rightHand' => $name('rightHand'),
                'equipment' => array_map(fn ($id) => $this->item($id)['name'], $worn),
            ],
            'hasTablet' => $this->hasTablet(),
            'tabletCode' => $state->tabletCode,
            'moves' => $state->moves,
            'isExiting' => $state->isExiting,
            'showManual' => $state->showManual,
        ];
        $state->showManual = false;
        $state->isExiting = false;
        return $view;
    }

    /* ---- Items ---- */

    /** An item's definition, with the changes from its current state. */
    private function item(string $id): array
    {
        $item = $this->game->items[$id] ?? $this->state->created[$id];
        $changes = $item['states'][$this->state->itemStates[$id] ?? ''] ?? [];
        return $changes + $item;
    }

    private function place(string $id): string
    {
        return $this->state->places[$id] ?? $this->game->items[$id]['place'] ?? 'gone';
    }

    /** Ids of the items in a place, those that never moved first. */
    private function contents(string $place): array
    {
        $unmoved = array_filter($this->game->items, fn ($item, $id) => $item['place'] === $place && !isset($this->state->places[$id]), ARRAY_FILTER_USE_BOTH);
        // A saved game can name items that the game's files no longer have.
        $moved = array_filter($this->state->places, fn ($at, $id) => $at === $place && (isset($this->game->items[$id]) || isset($this->state->created[$id])), ARRAY_FILTER_USE_BOTH);
        return array_merge(array_keys($unmoved), array_keys($moved));
    }

    private function put(string $id, string $place): void
    {
        unset($this->state->places[$id]);
        $this->state->places[$id] = $place;
        if ($place === 'gone' && isset($this->state->created[$id])) {
            unset($this->state->places[$id], $this->state->created[$id]);
        }
    }

    /** Ids of the items in a place, and in the open containers there. */
    private function reachable(string $place): array
    {
        $ids = [];
        foreach ($this->contents($place) as $id) {
            $ids[] = $id;
            if ($this->canReachInto($id)) {
                array_push($ids, ...$this->reachable("in:$id"));
            }
        }
        return $ids;
    }

    private function canReachInto(string $id): bool
    {
        $item = $this->item($id);
        return isset($item['accepts']) || (isset($item['contains']) && $this->isOpen($id));
    }

    private function isOpen(string $id): bool
    {
        return in_array($id, $this->state->opened, true);
    }

    private function isLocked(string $id): bool
    {
        $item = $this->item($id);
        return (!empty($item['locked']) || isset($item['lock'])) && !in_array($id, $this->state->unlocked, true);
    }

    /** Everything the player has: in hands, worn, and in slots. */
    private function carried(): array
    {
        $worn = $this->contents('worn');
        $ids = array_merge($this->reachable('leftHand'), $this->reachable('rightHand'));
        foreach ($worn as $id) {
            for ($i = 0; $i < ($this->item($id)['slots'] ?? 0); $i++) {
                array_push($ids, ...$this->reachable("slot:$id:$i"));
            }
        }
        return array_merge($ids, $worn);
    }

    /** Finds an item by name, in the room first and then among what the player has. */
    private function find(string $name, bool $anyCase = false): ?string
    {
        $here = $this->isDark() ? [] : $this->reachable("room:{$this->state->room}");
        foreach (array_merge($here, $this->carried()) as $id) {
            $itemName = $this->item($id)['name'];
            if ($itemName === $name || ($anyCase && strcasecmp($itemName, $name) === 0)) {
                return $id;
            }
        }
        return null;
    }

    /**
     * Works out what the player's text refers to.
     *
     * @return array{?string, ?string} [place, item id]. A hand or slot has a place, and an item if
     *         something is in it. A named item has an item only. Both are null when there is nothing.
     */
    private function resolve(string $text, bool $anyCase = false): array
    {
        $text = preg_replace('/^me\s*\.\s*/', '', trim($text));
        $place = null;
        if (in_array($text, self::HANDS, true)) {
            $place = $text;
        } elseif (preg_match('/^(\w+)\[(\d+)\]$/', $text, $m)) {
            foreach ($this->contents('worn') as $id) {
                if ($this->item($id)['name'] === $m[1] && (int) $m[2] < ($this->item($id)['slots'] ?? 0)) {
                    $place = "slot:$id:" . (int) $m[2];
                }
            }
        }
        return $place ? [$place, $this->contents($place)[0] ?? null] : [null, $this->find($text, $anyCase)];
    }

    /** Like resolve(), for when an item is needed. Says what is wrong when there is none. */
    private function needItem(string $text, bool $anyCase = false): ?string
    {
        [$place, $id] = $this->resolve($text, $anyCase);
        if (!$id) {
            $this->say($place ? 'Your ' . $this->placeName($place) . ' is empty.' : "I don't know what " . English::a(trim($text)) . ' is.');
        }
        return $id;
    }

    private function placeName(string $place): string
    {
        if (preg_match('/^slot:(.+):(\d+)$/', $place, $m)) {
            return "{$this->item($m[1])['name']}[$m[2]]";
        }
        return $place;
    }

    private function inspect(string $what): void
    {
        $what = trim(rtrim(trim($what), ';'));
        $direction = self::direction($what);
        if ($direction && !$this->isDark()) {
            $to = $this->exits()[$direction] ?? null;
            $where = ['up' => 'Above you', 'down' => 'Below you'][$direction] ?? "To your $direction";
            $this->say($to ? "$where, there is " . English::a($this->game->rooms[$to]['name']) . '.' : $this->wonder($direction));
            return;
        }
        if ($what === 'me') {
            $has = array_map($this->named(...), $this->carried());
            $this->say($has ? 'You have ' . English::join($has) . '.' : 'Your hands are empty.');
            return;
        }
        if (strcasecmp($what, $this->room()['name']) === 0) {
            $this->say($this->lookAround());
            return;
        }
        $id = $this->needItem($what, true);
        if (!$id) {
            return;
        }
        $place = $this->place($id);
        if (in_array($place, self::HANDS, true)) {
            $this->say("The {$this->item($id)['name']} is in your $place.");
        } elseif (str_starts_with($place, 'slot:')) {
            $this->say("The {$this->item($id)['name']} is in your {$this->placeName($place)}.");
        }
        $this->say($this->describe($id));
        $this->runEffects($this->item($id)['when_inspected'] ?? []);
    }

    private function describe(string $id): string
    {
        $item = $this->item($id);
        $worn = $this->place($id) === 'worn';
        if (isset($item['blocks']) && !isset($item['description'])) {
            return match (true) {
                $this->isLocked($id) => "There is a locked {$item['name']} to your {$item['blocks']}.",
                $this->isOpen($id) => "There is an open {$item['name']} to your {$item['blocks']}.",
                default => "There is a closed {$item['name']} to your {$item['blocks']}.",
            };
        }
        $text = $worn && is_string($item['wearable'] ?? null)
            ? $item['wearable']
            : ($item['description'] ?? "You don't see anything interesting about the {$item['name']}.");
        if ($worn && isset($item['slots'])) {
            $text .= "  The contents of your {$item['name']} are:";
            for ($i = 0; $i < $item['slots']; $i++) {
                $inside = $this->contents("slot:$id:$i")[0] ?? null;
                $text .= "\n  {$item['name']}[$i] = " . ($inside ? $this->item($inside)['name'] : 'null') . ';';
            }
        }
        return $this->canReachInto($id) ? $text . $this->listItems("in:$id", 'You see inside') : $text;
    }

    private function assign(string $target, string $source): void
    {
        $item = $this->needItem($source);
        if (!$item) {
            return;
        }
        [$to, $container] = $this->resolve($target);
        $name = $this->item($item)['name'];
        $targetName = preg_replace('/^me\s*\.\s*/', '', $target);
        if ($targetName === 'room') {
            $to = "room:{$this->state->room}";
        } elseif (!$to && !$container) {
            $this->say("I don't know what " . English::a($targetName) . ' is.');
            return;
        }
        $from = $this->place($item);
        // leftHand = rightHand; swaps what is in them
        if (in_array($to, self::HANDS, true) && in_array(preg_replace('/^me\s*\.\s*/', '', $source), self::HANDS, true) && $to !== $from) {
            $other = $this->contents($to)[0] ?? null;
            $this->put($item, $to);
            if ($other) {
                $this->put($other, $from);
            }
            $this->state->moves++;
            $this->say('The contents of your hands were swapped.');
            return;
        }
        if (empty($this->item($item)['takeable'])) {
            $this->say("You can't pick up the $name.");
            return;
        }
        if (!$to) {
            $definition = $this->item($container);
            if (isset($definition['slots'])) {
                $this->say($this->place($container) === 'worn'
                    ? "You must use the {$definition['name']} like an array, as in {$definition['name']}[0], {$definition['name']}[1], and so on. The {$definition['name']} will only hold {$definition['slots']} items."
                    : "You must equip the {$definition['name']} first.");
                return;
            }
            if ($container === $item || !(isset($definition['accepts']) || isset($definition['contains']))) {
                $this->say("The {$definition['name']} is no place for " . English::a($name) . '.');
                return;
            }
            if (!$this->canReachInto($container)) {
                $this->say("The {$definition['name']} is closed.");
                return;
            }
            if (isset($definition['accepts']) && !in_array($name, $definition['accepts'], true)) {
                $this->say("You cannot put the $name in the {$definition['name']}.");
                return;
            }
            $to = "in:$container";
        }
        if ($to === $from) {
            $this->say('It would seem ' . English::a($name) . ' is already there.');
            return;
        }
        $this->state->moves++;
        $this->moveItem($item, $to);
        if ($container && str_starts_with($to, 'in:')) {
            $this->runEffects($this->item($container)['when_filled'] ?? []);
        }
    }

    /** Puts an item somewhere, says so, and lets the game react. */
    private function moveItem(string $item, string $to): void
    {
        $name = $this->item($item)['name'];
        $from = $this->place($item);
        if (!str_starts_with($to, 'room:') && !str_starts_with($to, 'in:')) {
            foreach ($this->contents($to) as $old) {
                $this->put($old, 'gone'); // like a Java variable, a hand forgets its old value
            }
        }
        $this->put($item, $to);
        $this->say(match (true) {
            str_starts_with($to, 'room:') => "You put the $name down.",
            str_starts_with($to, 'in:') => "The $name has been assigned to the {$this->item(substr($to, 3))['name']}.",
            (bool) preg_match('/^slot:(.+):(\d+)$/', $to, $m) => "The $name has been assigned to your {$this->item($m[1])['name']} into slot $m[2].",
            default => "The $name has been assigned to your $to.",
        });
        $home = $this->game->items[$item]['place'] ?? null;
        if ($from === $home) {
            $this->runEffects($this->item($item)['when_taken'] ?? []);
        }
    }

    private function create(string $target, string $class, string $arguments): void
    {
        if (!in_array($class, $this->game->settings['player_can_create'] ?? [], true)) {
            $this->say('You cannot instantiate ' . English::a($class) . '.');
            return;
        }
        if (!preg_match('/^"([^"]+)"$/', $arguments, $m)) {
            $this->say('You must pass in a plaintext secret as a String in order to instantiate ' . English::a($class) . '.');
            return;
        }
        [$to] = $this->resolve($target);
        if (!$to) {
            $this->say('You need to assign the new ' . $class . ' to leftHand, rightHand, or a backpack slot.');
            return;
        }
        $secret = $m[1];
        $name = lcfirst(str_replace(' ', '', ucwords(strtolower(preg_replace('/[^A-Za-z0-9]+/', ' ', "$secret $class")))));
        $number = count($this->state->commands);
        $id = "created/$number/$name";
        $this->state->created[$id] = [
            'name' => $name,
            'description' => "It's a $class you created with the secret $secret.",
            'takeable' => true,
            strtolower($class) => $secret,
        ];
        $this->state->moves++;
        $this->say("You have instantiated a new $class called $name with the secret $secret.");
        $this->moveItem($id, $to);
    }

    private function equip(string $what): void
    {
        $id = $this->needItem($what);
        if (!$id) {
            return;
        }
        $item = $this->item($id);
        if (empty($item['wearable'])) {
            $this->say('You cannot wear ' . English::a($item['name']) . '.  You might try carrying it instead.');
            return;
        }
        if ($this->place($id) === 'worn') {
            $this->say("You have already equipped the {$item['name']}.");
            return;
        }
        $this->state->moves++;
        $home = $this->place($id) === ($this->game->items[$id]['place'] ?? null);
        $this->put($id, 'worn');
        $this->say(is_string($item['wearable']) ? $item['wearable'] : "You have equipped the {$item['name']}.");
        if ($home) {
            $this->runEffects($item['when_taken'] ?? []);
        }
    }

    private function turnKey(string $what, string $action, string $with): void
    {
        $id = $this->needItem($what);
        $key = $id ? $this->needItem($with) : null;
        if (!$id || !$key) {
            return;
        }
        $item = $this->item($id);
        $keyItem = $this->item($key);
        if (empty($item['locked']) && !isset($item['lock'])) {
            $this->say("You cannot $action the {$item['name']}.");
            return;
        }
        if (!isset($keyItem['key'])) {
            $this->say("You cannot $action the {$item['name']} with " . English::a($keyItem['name']) . '.');
            return;
        }
        $this->state->moves++;
        $isDoor = isset($item['blocks']);
        if (!isset($item['lock']) || (string) $item['lock'] !== (string) $keyItem['key']) {
            $this->say($isDoor ? "You insert the key, but it doesn't fit the lock." : 'You turn the key and nothing happens.');
            return;
        }
        if ($action === 'unlock') {
            if (!$this->isLocked($id)) {
                $this->say("The {$item['name']} is already unlocked.");
                return;
            }
            $this->say($isDoor
                ? "You unlocked the {$item['name']} to the {$item['blocks']}, and it swings open."
                : "You turn the key and the {$item['name']} unlocks.");
            $this->open($id);
        } else {
            $this->close($id);
            $this->state->unlocked = array_values(array_diff($this->state->unlocked, [$id]));
            $this->say($isDoor
                ? "You closed and locked the {$item['name']}, and it is now blocking your way to the {$item['blocks']}."
                : "You turn the key and the {$item['name']} locks.");
        }
    }

    private function callItem(string $what, string $method): void
    {
        $id = $this->needItem($what);
        if (!$id) {
            return;
        }
        $item = $this->item($id);
        $this->state->moves++;
        if ($method === 'wind') {
            if (empty($item['windable_light'])) {
                $this->state->moves--;
                $this->say("You cannot wind the {$item['name']}.");
                return;
            }
            $this->state->light = $id;
            $this->say("You wind the {$item['name']} and it now shines brightly and lights up the darkness.");
            $this->say($this->lookAround());
            return;
        }
        $opens = isset($item['blocks']) ? empty($item['states']) : isset($item['contains']);
        if (!$opens) {
            $this->state->moves--;
            $this->say("You cannot $method the {$item['name']}.");
        } elseif ($method === 'close') {
            if ($this->isOpen($id)) {
                $this->close($id);
                $this->say("You closed the {$item['name']}.");
            } else {
                $this->say("The {$item['name']} is already closed.");
            }
        } elseif ($this->isLocked($id)) {
            $this->say("You tried to open the {$item['name']}, but it will not budge.  It is locked.");
        } elseif ($this->isOpen($id)) {
            $this->say("The {$item['name']} is already open.");
        } else {
            $this->say("The {$item['name']} is now open.");
            $this->open($id);
        }
    }

    private function open(string $id): void
    {
        foreach (['unlocked', 'opened', 'unblocked'] as $list) {
            if (!in_array($id, $this->state->$list, true)) {
                $this->state->$list[] = $id;
            }
        }
        $this->runEffects($this->item($id)['when_opened'] ?? []);
        $this->checkAllOpen($id);
    }

    private function close(string $id): void
    {
        $this->state->opened = array_values(array_diff($this->state->opened, [$id]));
        $this->state->unblocked = array_values(array_diff($this->state->unblocked, [$id]));
    }

    private function checkAllOpen(string $opened): void
    {
        $roomId = $this->state->room;
        $rule = $this->room()['when_all_open'] ?? null;
        if (!$rule || in_array($roomId, $this->state->rulesDone, true)) {
            return;
        }
        $ids = array_map(fn ($name) => "$roomId/$name", $rule['items']);
        if (!in_array($opened, $ids, true)) {
            return;
        }
        $left = count(array_diff($ids, $this->state->opened));
        if ($left) {
            $this->say(str_replace('{left}', (string) $left, $rule['progress'] ?? ''));
        } else {
            $this->state->rulesDone[] = $roomId;
            $this->runEffects($rule['then'] ?? []);
        }
    }

    /* ---- Effects: what the game's files can make happen ---- */

    private function runEffects(array $effects): void
    {
        $roomId = $this->state->room;
        $moved = false;
        foreach ($effects as $effect) {
            foreach ($effect as $what => $value) {
                switch ($what) {
                    case 'say':
                        $this->say(rtrim($value));
                        break;
                    case 'picture':
                        $this->state->pictures[$roomId] = $value;
                        break;
                    case 'open':
                        $this->open("$roomId/$value");
                        break;
                    case 'unblock':
                        $this->state->unblocked[] = "$roomId/$value";
                        break;
                    case 'reveal':
                        $this->put("$roomId/$value", "room:$roomId");
                        break;
                    case 'remove':
                        if ($id = $this->find($value)) {
                            $this->put($id, 'gone');
                        }
                        break;
                    case 'set_state':
                        foreach ($value as $name => $itemState) {
                            $this->state->itemStates["$roomId/$name"] = $itemState;
                        }
                        break;
                    case 'connect':
                        foreach ($value as $direction => $to) {
                            $this->state->exits[$roomId][$direction] = $to;
                            $this->state->exits[$to][self::OPPOSITES[$direction]] = $roomId;
                        }
                        break;
                    case 'move_player':
                        $this->goTo($value);
                        $moved = true;
                        break;
                }
            }
        }
        if ($moved) {
            $this->say("\n" . $this->lookAround());
        }
    }

    /* ---- The tablet ---- */

    private function hasTablet(): bool
    {
        foreach ($this->contents('worn') as $id) {
            if (!empty($this->item($id)['tablet'])) {
                return true;
            }
        }
        return false;
    }

    private function runTablet(string $method, string $arguments): void
    {
        if (!$this->hasTablet()) {
            $this->say("You don't have a tablet equipped.");
            return;
        }
        if ($arguments !== '') {
            $this->say("The tablet can only run methods that take no arguments, as in tablet.$method();");
            return;
        }
        // A puzzle can't be worked in the dark.
        $puzzle = $this->isDark() ? null : ($this->room()['tablet_puzzle'] ?? null);
        $holding = array_map(fn ($id) => $this->item($id)['name'], $this->carried());
        foreach ($puzzle['needs'] ?? [] as $need) {
            if (!in_array($need['holding'], $holding, true)) {
                $this->say($need['otherwise']);
                return;
            }
        }
        $result = $this->java->run(Tablet::request($this->game, $puzzle, $holding, $this->state->tabletCode, $method));
        $printed = rtrim($result['output']);
        if ($printed !== '') {
            $this->say("$printed\n");
        }
        switch ($result['status']) {
            case 'compile_error':
                $this->say("There was a problem compiling your Java tablet code.\n" . $result['detail']);
                return;
            case 'no_method':
                $this->say("There is no method $method() on your tablet." . ($result['detail'] !== '' ? "  It has: {$result['detail']}." : ''));
                return;
            case 'timeout':
                $this->say('Your code ran too long and was stopped.  Does it have a loop that never ends?');
                return;
            case 'error':
                $this->say("There was a problem executing your Java tablet code.\n" . $result['detail']);
                return;
        }
        $this->state->moves++;
        if ($puzzle) {
            $this->runEffects($puzzle[$result['status'] === 'solved' ? 'when_solved' : 'when_not_solved'] ?? []);
        } elseif ($printed === '') {
            $this->say($this->isDark()
                ? "Your code executed, but it's too dark to see whether anything happened."
                : 'Your code executed, but did not print to the standard output stream.  There are no puzzles in the room that need to be solved.');
        }
    }
}
