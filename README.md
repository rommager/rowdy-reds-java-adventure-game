# Rowdy Red's Java Adventure

Text adventure games that teach Java programming.

| Folder | What it holds |
| --- | --- |
| [portal](portal) | The start page, which lists the games in [games.json](portal/games.json) |
| [classic](classic) | The original 2015 game, Quest of Count Castle, with its own [README](classic/README.md) and [install guide](classic/INSTALL.md) |
| [docker](docker) | The Docker setup that runs the whole site |

## Run it

```
docker compose -f docker/docker-compose.yml up --build
```

- Portal: http://localhost:9080/
- Classic game: http://localhost:9080/classic/

## Add a game to the portal

Add an entry to [portal/games.json](portal/games.json) with a `title` and a `url`. You can also give it an `edition`, a `description` and an `image`.
