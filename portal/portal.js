// Lists the games in games.json. To add a game, add an entry there:
// title, url, and optionally edition, description and image.
(function () {
  var list = document.getElementById("games");
  var message = document.getElementById("message");

  function addText(parent, tag, className, text) {
    if (!text) return;
    var element = document.createElement(tag);
    element.className = className;
    element.textContent = text;
    parent.appendChild(element);
  }

  function addGame(game) {
    var item = document.createElement("li");
    var link = document.createElement("a");
    link.href = game.url;
    if (game.image) {
      var image = document.createElement("img");
      image.src = game.image;
      image.alt = "";
      link.appendChild(image);
    }
    var details = document.createElement("div");
    details.className = "details";
    addText(details, "h2", "title", game.title);
    addText(details, "p", "edition", game.edition);
    addText(details, "p", "description", game.description);
    link.appendChild(details);
    item.appendChild(link);
    list.appendChild(item);
  }

  fetch("games.json", { cache: "no-cache" })
    .then(function (response) {
      if (!response.ok) throw new Error("games.json returned " + response.status);
      return response.json();
    })
    .then(function (data) {
      data.games.forEach(addGame);
      if (!data.games.length) message.textContent = "There are no games yet.";
    })
    .catch(function (error) {
      console.error(error);
      message.textContent = "The game list could not be loaded. Please try again.";
    });
})();
