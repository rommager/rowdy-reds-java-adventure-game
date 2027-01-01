# Game engine

Runs text adventures that teach Java. The engine knows nothing about any one game: each game is a folder of text files, pictures and compiled Java puzzles.

```
games/my-game/
  game.yaml          title, starting room
  rooms/*.yaml       one file per room; the file name is the room's id
  images/            pictures
  puzzles.jar        compiled Java puzzles, if the game has any
puzzles/my-game/
  *.java             source of the puzzles (package puzzles)
  solution/          walkthrough.txt and Tablet.txt, used by the tests (optional)
```

Play it at `/play/?game=my-game`, and add it to [portal/games.json](../portal/games.json) to list it. Use only lower case letters, digits and hyphens in the folder name. Changes to a game's files show up on the next command, without a restart.

The browser can only load a game's pictures. The room files, `puzzles.jar` and the puzzle source are never served.

## Make a game

1. Write `game.yaml` and the rooms. [Quest of Count Castle Refactor](../games/quest-of-count-castle-refactor) is a full example.
2. If it has Java puzzles, write them in `puzzles/my-game/` and run `engine/bin/build-puzzles.sh my-game` (needs JDK 17 or newer). Run it again after each change to the Java.
3. Check it for mistakes:

   ```
   docker compose -f docker/docker-compose.yml exec phpapp php /var/www/engine/bin/check-game.php my-game
   ```

## game.yaml

| Word | Meaning |
| --- | --- |
| `title`, `start` | The name, and the id of the first room. Both are required |
| `goal` | One line for the help screen |
| `dark_picture` | The picture for rooms that are too dark to see |
| `player_can_create` | Classes the player can create, as in `leftHand = new Key("a phrase");` |

## Rooms

```yaml
name: Cloak Room
picture: cloakRoom.jpg
description: You are in a small cloak room.
exits:
  north: foyer
items:
  rustyKey:
    takeable: true
    key: rusty
```

| Word | Meaning |
| --- | --- |
| `name`, `picture`, `description` | Required |
| `exits` | Direction (`up`, `down`, `north`, `south`, `east`, `west`) and room id. Exits go one way, so give the other room one too |
| `items` | What is in the room; see below |
| `dark: true` | The player needs a light here |
| `tablet_puzzle` | A Java puzzle; see below |
| `when_all_open` | `items` to open, a `progress` message (`{left}` is how many remain), and `then`, a list of effects |

## Items

An item's name is a Java variable name, such as `rustyKey`. Every word is optional.

| Word | Meaning |
| --- | --- |
| `description` | What `inspect` says |
| `plural: true` | For a name such as `beds`, so the game doesn't say "a beds" |
| `takeable: true` | The player can pick it up |
| `hidden: true` | Not there until a `reveal` effect |
| `key: word` | Opens anything whose `lock` is the same word |
| `lock: word` | Starts locked. `locked: true` is a lock that no key fits |
| `blocks: north` | A door, or anything else in the way. `blocked_message` is what the player is told |
| `leads_nowhere: true` | It blocks a direction with no exit, on purpose |
| `wearable` | `true`, or the text shown when the player equips it |
| `slots: 5` | Once equipped, it holds items as in `backpack[0]` |
| `tablet: true` | Once equipped, the player can write Java |
| `windable_light: true` | `lamp.wind();` lights it until the player leaves the room |
| `contains` | A container that opens and closes, and the items inside it |
| `accepts: [meat]` | An open container that takes only these items |
| `states` | Named versions of the item, each with its own `description` and `when_inspected` |
| `when_taken`, `when_opened`, `when_filled`, `when_inspected` | Lists of effects |

## Effects

Each is a line in a list, and they run in order.

| Effect | Meaning |
| --- | --- |
| `say: text` | Tell the player something |
| `picture: file.jpg` | Change this room's picture |
| `open: door`, `unblock: dog`, `reveal: key` | Change an item in this room |
| `remove: meat` | Take an item out of the game |
| `set_state: { dog: asleep }` | Switch an item to one of its `states` |
| `connect: { up: tower }` | Add an exit here, and the way back there |
| `move_player: limbo` | Send the player to a room |

## Java puzzles

The player writes methods on the tablet and runs one with `tablet.myMethod();`. The engine creates the room's objects, runs the method, and then asks one of them whether the puzzle is solved.

```yaml
tablet_puzzle:
  needs:
    - holding: handle
      otherwise: The crank has no handle.
  objects:
    handle: { class: CrankHandle }
    portcullis: { class: Portcullis }
    crank: { class: Crank, with: [$portcullis] }
  solved_when: portcullis.isRaised
  when_solved:
    - open: portcullis
```

- `objects` are the variables the player's code can use, created in order. Each has a `class` from `puzzles.jar` and the values to create it `with`; `$name` means an earlier object. An object can instead have a `type` with a `value`, or with `from: object.method` to get it from another object, or be the `same_as` another.
- An object can also be a list of choices with `if_holding: item`. The first choice that applies is used.
- `solved_when` is `object.method`, or `not object.method`, for a method that returns a boolean.
- `fails_on` lists exceptions that mean the player failed, rather than that the code is broken.
- `when_solved` and `when_not_solved` are lists of effects.
- The tablet holds the player's methods for every puzzle, so a variable name must have the same type in every room that uses it. The checker reports any that don't.

## How it works

- `public/` is the game page and `api.php`, which plays one command. `src/` is the engine. Progress is kept in the PHP session as JSON.
- `runner/` is a small Java web service that compiles and runs tablet code. Each run gets its own process, which is stopped after 2 seconds and can use 64 MB.
- In Docker the runner has no internet access and a read-only disk. It does share one container between players, so add stronger isolation before putting the site on the public internet.

## Tests

`php engine/tests/run.php` checks every game's files, plays each walkthrough to the end, and tries tablet code that goes wrong. To run it outside Docker:

```
composer install -d engine
javac -d /tmp/runner engine/runner/*.java
java -cp /tmp/runner JavaRunner games 8081 &
php engine/tests/run.php
```
