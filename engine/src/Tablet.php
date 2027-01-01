<?php

namespace Engine;

/** Turns a room's tablet_puzzle into what the Java runner needs. */
final class Tablet
{
    /** @param string[] $holding names of the items the player has */
    public static function request(Game $game, ?array $puzzle, array $holding, string $code, string $method): array
    {
        $declarations = '';
        foreach ($game->javaObjects() as $name => $type) {
            $declarations .= "public $type $name; ";
        }
        $setup = '';
        foreach ($puzzle['objects'] ?? [] as $name => $object) {
            $setup .= "$name = " . self::value($object, $holding) . '; ';
        }
        $solved = 'false';
        if ($puzzle) {
            [$not, $call] = self::question($puzzle['solved_when']);
            $solved = ($not ? '!' : '') . "$call()";
        }
        return [
            'game' => $game->id,
            'declarations' => $declarations,
            'setup' => $setup,
            'code' => $code,
            'method' => $method,
            'solved' => $solved,
            'fails_on' => implode(',', $puzzle['fails_on'] ?? []),
        ];
    }

    /** Splits "not dragon.isAlive" into [true, "dragon.isAlive"]. Null when it isn't object.method. */
    public static function question(string $text): ?array
    {
        return preg_match('/^(not )?(\w+\.\w+)$/', $text, $m) ? [$m[1] !== '', $m[2]] : null;
    }

    private static function value(array $object, array $holding): string
    {
        if (array_is_list($object)) {
            foreach ($object as $choice) {
                if (!isset($choice['if_holding']) || in_array($choice['if_holding'], $holding, true)) {
                    return self::value($choice, $holding);
                }
            }
            return 'null';
        }
        if (isset($object['same_as'])) {
            return $object['same_as'];
        }
        if (isset($object['class'])) {
            $arguments = array_map(self::literal(...), $object['with'] ?? []);
            return "new {$object['class']}(" . implode(', ', $arguments) . ')';
        }
        return isset($object['from']) ? "{$object['from']}()" : self::literal($object['value'] ?? null);
    }

    private static function literal(mixed $value): string
    {
        if (is_string($value) && preg_match('/^\$(\w+)$/', $value, $m)) {
            return $m[1];
        }
        return json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
