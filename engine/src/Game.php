<?php

namespace Engine;

use Symfony\Component\Yaml\Yaml;

/**
 * A game definition, read from a folder in games/. It never changes while playing:
 * everything that changes is in State.
 */
final class Game
{
    /** Room id => room definition. */
    public array $rooms = [];

    /**
     * Item id => item definition. Names can repeat between rooms (there are several doors),
     * so an item's id is "room-id/name". 'name' and 'place' (where it starts) are added here.
     */
    public array $items = [];

    public function __construct(public readonly string $id, public readonly string $folder, public array $settings)
    {
    }

    public static function exists(string $gamesFolder, string $id): bool
    {
        return preg_match('/^[a-z0-9-]+$/', $id) && is_file("$gamesFolder/$id/game.yaml");
    }

    public static function load(string $gamesFolder, string $id): self
    {
        $folder = "$gamesFolder/$id";
        $game = new self($id, $folder, Yaml::parseFile("$folder/game.yaml"));
        foreach (glob("$folder/rooms/*.yaml") as $file) {
            $roomId = basename($file, '.yaml');
            $room = Yaml::parseFile($file);
            $game->rooms[$roomId] = is_array($room) ? $room : [];
            $game->addItems($roomId, $room['items'] ?? [], "room:$roomId");
        }
        return $game;
    }

    private function addItems(string $roomId, array $items, string $place): void
    {
        foreach ($items as $name => $item) {
            $item = is_array($item) ? $item : [];
            $itemId = "$roomId/$name";
            $item['name'] = (string) $name;
            $item['place'] = empty($item['hidden']) ? $place : 'hidden';
            $this->items[$itemId] = $item;
            $this->addItems($roomId, $item['contains'] ?? [], "in:$itemId");
        }
    }

    public function title(): string
    {
        return $this->settings['title'];
    }

    /**
     * The Java objects of every puzzle in the game, as name => type. One tablet holds the
     * player's methods for all puzzles, so all of them must compile in every room.
     *
     * @param array|null $conflicts filled with names that puzzles declare with different types
     */
    public function javaObjects(?array &$conflicts = null): array
    {
        $types = [];
        foreach ($this->rooms as $roomId => $room) {
            $objects = $room['tablet_puzzle']['objects'] ?? [];
            foreach ($objects as $name => $object) {
                $type = self::javaType($object, $objects);
                if (isset($types[$name]) && $types[$name] !== $type) {
                    $conflicts[] = [$roomId, $name, $type, $types[$name]];
                }
                $types[$name] = $type;
            }
        }
        return $types;
    }

    private static function javaType(array $object, array $objects): ?string
    {
        if (isset($object['same_as'])) {
            $object = $objects[$object['same_as']] ?? [];
        }
        $object = $object[0] ?? $object;
        return $object['type'] ?? $object['class'] ?? null;
    }
}
