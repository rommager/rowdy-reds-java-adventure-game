module app {
  var main = angular.module("RowdyRedApp", ["ngRoute", "ngResource", "ngSanitize", "ui.bootstrap", "ui.ace", "ng-showdown" ]);

  main.config(routeConfig);

  routeConfig.$inject = ["$routeProvider", "$locationProvider"];
  function routeConfig($routeProvider: ng.route.IRouteProvider, $locationProvider: ng.ILocationProvider): void {
    // AngularJS 1.6+ defaults to "#!"; keep the "#/" links this app uses.
    $locationProvider.hashPrefix("");
    $routeProvider
      .when('/docs/:docName', {
        templateUrl: "./views/view-manual-inline.html",
        controller: "UserManualCtrl as vm"
      })
      .otherwise("/docs/contents");
  }
}
