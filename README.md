# Rowdy Red's Java Adventure

Text adventure games that teach Java programming.

| Folder | What it holds |
| --- | --- |
| [portal](portal) | The start page, which lists the games in [games.json](portal/games.json) |
| [classic](classic) | The original 2015 game, Quest of Count Castle, with its own [README](classic/README.md) and [install guide](classic/INSTALL.md) |
| [engine](engine) | The new game engine, which runs any game in `games`, with a [guide to writing games](engine/README.md) |
| [games](games) | Games for the new engine, one folder each: text files, pictures and a `puzzles.jar` |
| [puzzles](puzzles) | The Java source and solutions of those games' puzzles, which players can't see |
| [docker](docker) | The Docker setup that runs the whole site |

## Run it

```
docker compose -f docker/docker-compose.yml up --build
```

- Portal: http://localhost:9080/
- Classic game: http://localhost:9080/classic/
- Quest of Count Castle Refactor: http://localhost:9080/play/?game=quest-of-count-castle-refactor

## Add a game to the portal

Add an entry to [portal/games.json](portal/games.json) with a `title` and a `url`. You can also give it an `edition`, a `description` and an `image`.
