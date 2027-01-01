#!/bin/sh
# Builds a game's puzzles.jar from its Java source in puzzles/<game>/.
# Usage: engine/bin/build-puzzles.sh <game>      (needs a JDK, 17 or newer)
set -e
cd "$(dirname "$0")/../.."
game=$1
if [ -z "$game" ] || [ ! -d "puzzles/$game" ]; then
  echo "Usage: $0 <game>, where puzzles/<game> holds the Java source" >&2
  exit 1
fi
classes=$(mktemp -d)
trap 'rm -rf "$classes"' EXIT
javac --release 17 -d "$classes" puzzles/"$game"/*.java
jar --create --file "games/$game/puzzles.jar" --no-manifest --date 2000-01-01T00:00:00Z -C "$classes" .
echo "Built games/$game/puzzles.jar"
