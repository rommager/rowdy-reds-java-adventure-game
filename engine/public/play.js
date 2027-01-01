// Plays the game named in the address: play/?game=<folder name in games/>
(function () {
  var game = new URLSearchParams(location.search).get("game") || "";
  var $ = function (id) { return document.getElementById(id); };
  var consoleBox = $("console"), input = $("command"), tablet = makeTablet();
  var history = [], historyAt = 0, draft = "", queue = [], busy = false;

  /* ---- The server ---- */

  function request(options) {
    return fetch("api.php" + (options ? "" : "?game=" + encodeURIComponent(game)), options).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (data) {
        if (!response.ok || data.error) throw new Error(data.error || "The game server had a problem.");
        return data;
      });
    });
  }

  function runNext() {
    if (busy || !queue.length) return;
    var command = queue.shift();
    setBusy(true);
    request({
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ game: game, command: command, tabletCode: tablet.get() })
    }).then(function (data) { show(data, command); }, function (error) {
      queue = [];
      addLine("\n> " + command, "command");
      addLine("\n" + error.message);
    }).then(function () {
      setBusy(false);
      runNext();
    });
  }

  function setBusy(on) {
    busy = on;
    document.body.classList.toggle("busy", on);
  }

  /* ---- The page ---- */

  function addLine(text, className) {
    var line = document.createElement("span");
    line.textContent = text;
    if (className) line.className = className;
    consoleBox.appendChild(line);
    consoleBox.scrollTop = consoleBox.scrollHeight;
  }

  function show(data) {
    $("title").textContent = data.gameName;
    document.title = data.roomName + " - " + data.gameName;
    // The story is plain text, with "> " at the start of each command.
    consoleBox.textContent = "";
    data.consoleHistory.split(/^(> .*)$/m).forEach(function (part, i) {
      addLine(part, i % 2 ? "command" : "");
    });
    if (data.imageUrl) $("picture").src = data.imageUrl;
    $("picture").alt = "Picture of the room: " + data.roomName;
    history = data.commandHistory;
    historyAt = history.length;

    var player = data.player, parts = [data.roomName];
    if (data.obviousDirections.length) parts.push("Exits: " + data.obviousDirections.join(" "));
    if (player.leftHand) parts.push("Left hand: " + player.leftHand);
    if (player.rightHand) parts.push("Right hand: " + player.rightHand);
    if (player.equipment.length) parts.push("Equipped: " + player.equipment.join(", "));
    parts.push("Moves: " + data.moves);
    $("status").textContent = parts.join("  |  ");

    $("tabs").hidden = !data.hasTablet;
    if (!data.hasTablet) selectTab("command");
    if (data.showManual) $("manual").showModal();
    if (data.isExiting) $("goodbye").showModal();
  }

  function selectTab(name) {
    ["command", "tablet"].forEach(function (tab) {
      $(tab + "-panel").hidden = tab !== name;
      $(tab + "-tab").setAttribute("aria-selected", String(tab === name));
    });
    if (name === "tablet") tablet.focus(); else input.focus();
    consoleBox.scrollTop = consoleBox.scrollHeight;
  }

  // The tablet is an Ace editor, or a plain text box if Ace can't be loaded.
  function makeTablet() {
    var box = $("tablet");
    if (!window.ace) {
      return {
        get: function () { return box.value; },
        set: function (code) { box.value = code; },
        focus: function () { box.focus(); }
      };
    }
    var element = document.createElement("div");
    box.replaceWith(element);
    var editor = ace.edit(element, {
      mode: "ace/mode/java", theme: "ace/theme/solarized_light", tabSize: 2, wrap: true, showPrintMargin: false
    });
    editor.textInput.getElement().setAttribute("aria-label", "Tablet code, in Java");
    return {
      get: function () { return editor.getValue(); },
      set: function (code) { editor.setValue(code, -1); },
      focus: function () { editor.resize(); editor.focus(); }
    };
  }

  /* ---- Input ---- */

  $("command-panel").addEventListener("submit", function (event) {
    event.preventDefault();
    var command = input.value.trim();
    input.value = "";
    draft = "";
    if (command) queue.push(command);
    runNext();
  });

  // Pasting several lines runs each finished line.
  input.addEventListener("paste", function (event) {
    var text = event.clipboardData.getData("text");
    if (!/[\r\n]/.test(text)) return;
    event.preventDefault();
    var lines = (input.value + text).split(/\r\n|\r|\n/);
    input.value = lines.pop();
    queue = queue.concat(lines.map(function (line) { return line.trim(); }).filter(Boolean));
    runNext();
  });

  input.addEventListener("keydown", function (event) {
    var step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
    if (!step) return;
    event.preventDefault();
    var to = historyAt + step;
    if (to < 0 || to > history.length) return;
    if (historyAt === history.length) draft = input.value;
    historyAt = to;
    input.value = to === history.length ? draft : history[to];
    input.setSelectionRange(input.value.length, input.value.length);
  });

  $("command-tab").addEventListener("click", function () { selectTab("command"); });
  $("tablet-tab").addEventListener("click", function () { selectTab("tablet"); });
  $("help").addEventListener("click", function () { $("manual").showModal(); });

  setBusy(true);
  request().then(function (data) {
    tablet.set(data.tabletCode);
    show(data);
    input.focus();
  }, function (error) {
    consoleBox.textContent = error.message;
  }).then(function () {
    setBusy(false);
    runNext();
  });
})();
