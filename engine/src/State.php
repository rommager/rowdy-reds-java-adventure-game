<?php

namespace Engine;

/** Everything that changes while playing. Saved as JSON, and only what differs from the definition. */
final class State
{
    public string $room;
    public ?string $lastRoom = null;
    /** Item id => place, for items that have moved. Later moves come later in the list. */
    public array $places = [];
    /** Item id => definition, for items the player created. */
    public array $created = [];
    public array $unlocked = [];
    public array $opened = [];
    /** Items that no longer block the way. */
    public array $unblocked = [];
    /** Item id => state name. */
    public array $itemStates = [];
    /** Room id => picture. */
    public array $pictures = [];
    /** Room id => direction => room id, for exits added while playing. */
    public array $exits = [];
    /** Rooms whose when_all_open has happened. */
    public array $rulesDone = [];
    /** The item that is lighting up dark rooms. */
    public ?string $light = null;

    public int $moves = 0;
    public bool $isExiting = false;
    public bool $showManual = false;
    public string $console = '';
    public array $commands = [];
    public string $tabletCode = '';

    public function __construct(string $room)
    {
        $this->room = $room;
    }

    public function toJson(): string
    {
        return json_encode(get_object_vars($this), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function fromJson(string $json): self
    {
        $state = new self('');
        foreach (json_decode($json, true, 64, JSON_THROW_ON_ERROR) as $name => $value) {
            if (property_exists($state, $name)) {
                $state->$name = $value;
            }
        }
        return $state;
    }
}
