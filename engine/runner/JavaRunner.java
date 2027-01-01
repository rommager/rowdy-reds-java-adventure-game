import com.sun.net.httpserver.HttpExchange;
import com.sun.net.httpserver.HttpServer;
import java.io.ByteArrayOutputStream;
import java.io.File;
import java.io.IOException;
import java.io.InputStream;
import java.net.InetSocketAddress;
import java.net.URLDecoder;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.UUID;
import java.util.concurrent.Executors;
import java.util.concurrent.Semaphore;
import java.util.concurrent.TimeUnit;
import java.util.stream.Stream;
import javax.tools.Diagnostic;
import javax.tools.DiagnosticCollector;
import javax.tools.JavaCompiler;
import javax.tools.JavaFileObject;
import javax.tools.StandardJavaFileManager;
import javax.tools.ToolProvider;

/**
 * A small web service that compiles a player's tablet code against a game's puzzles.jar and runs
 * it. Each run gets its own Java process, so code that loops forever, exits or uses up memory
 * can't affect the service or another player.
 */
public class JavaRunner {

  private static final int MAX_REQUEST = 300_000;
  private static final int MAX_OUTPUT = 20_000;
  /** Above RunTablet's own limit, to also cover starting Java. */
  private static final int PROCESS_SECONDS = 10;
  private static final Semaphore RUNS = new Semaphore(4);

  private static Path games;
  private static String runnerClasses;

  record Result(String status, String output, String detail) { }

  public static void main(String[] args) throws Exception {
    games = Path.of(args[0]).toRealPath();
    runnerClasses = Path.of(JavaRunner.class.getProtectionDomain().getCodeSource().getLocation().toURI()).toString();
    int port = args.length > 1 ? Integer.parseInt(args[1]) : 8081;
    HttpServer server = HttpServer.create(new InetSocketAddress(port), 0);
    server.setExecutor(Executors.newFixedThreadPool(8));
    server.createContext("/run", JavaRunner::handle);
    server.start();
    System.out.println("Java runner is ready on port " + port);
  }

  private static void handle(HttpExchange exchange) throws IOException {
    int code = 200;
    String body;
    try {
      byte[] request = exchange.getRequestBody().readNBytes(MAX_REQUEST);
      Result result = run(parseForm(new String(request, StandardCharsets.UTF_8)));
      body = "{\"status\":" + json(result.status()) + ",\"output\":" + json(result.output())
          + ",\"detail\":" + json(result.detail()) + "}";
    } catch (Exception e) {
      e.printStackTrace();
      code = 500;
      body = "{\"problem\":" + json(String.valueOf(e)) + "}";
    }
    byte[] bytes = body.getBytes(StandardCharsets.UTF_8);
    exchange.getResponseHeaders().set("Content-Type", "application/json");
    exchange.sendResponseHeaders(code, bytes.length);
    exchange.getResponseBody().write(bytes);
    exchange.close();
  }

  private static Result run(Map<String, String> request) throws Exception {
    String game = request.getOrDefault("game", "");
    if (!game.matches("[a-z0-9-]+"))
      throw new IllegalArgumentException("Bad game name");
    Path jar = games.resolve(game).resolve("puzzles.jar");
    boolean hasJar = Files.isRegularFile(jar);
    String classPath = hasJar ? jar.toString() : "";

    RUNS.acquire();
    Path folder = Files.createTempDirectory("tablet");
    try {
      // The player's code starts on line 1, so that compile errors give the player's line numbers.
      String source = (hasJar ? "import puzzles.*; " : "") + "public class Tablet { " + request.getOrDefault("code", "")
          + "\n" + request.getOrDefault("declarations", "")
          + "\npublic Tablet() { " + request.getOrDefault("setup", "") + "}"
          + "\npublic boolean isSolved__() { return " + request.getOrDefault("solved", "false") + "; }\n}\n";
      String errors = compile(folder, classPath, source);
      if (errors != null)
        return new Result("compile_error", "", errors);
      return execute(folder, classPath, request.getOrDefault("method", ""), request.getOrDefault("fails_on", ""));
    } finally {
      RUNS.release();
      try (Stream<Path> files = Files.walk(folder)) {
        for (Path file : files.sorted(Comparator.reverseOrder()).toList())
          Files.deleteIfExists(file);
      }
    }
  }

  private static String compile(Path folder, String classPath, String source) throws IOException {
    Path file = folder.resolve("Tablet.java");
    Files.writeString(file, source);
    JavaCompiler compiler = ToolProvider.getSystemJavaCompiler();
    DiagnosticCollector<JavaFileObject> problems = new DiagnosticCollector<>();
    try (StandardJavaFileManager manager = compiler.getStandardFileManager(problems, null, null)) {
      List<String> options = List.of("-d", folder.toString(), "-classpath", classPath, "-proc:none");
      if (compiler.getTask(null, manager, problems, options, null, manager.getJavaFileObjects(file)).call())
        return null;
    }
    List<String> lines = new ArrayList<>();
    for (Diagnostic<? extends JavaFileObject> problem : problems.getDiagnostics())
      if (problem.getKind() == Diagnostic.Kind.ERROR && lines.size() < 10)
        lines.add("Error on line " + problem.getLineNumber() + ": " + problem.getMessage(Locale.ENGLISH));
    return String.join("\n", lines);
  }

  private static Result execute(Path folder, String classPath, String method, String failsOn) throws Exception {
    String javaCommand = Path.of(System.getProperty("java.home"), "bin", "java").toString();
    String fullPath = runnerClasses + File.pathSeparator + folder + File.pathSeparator + classPath;
    ProcessBuilder builder = new ProcessBuilder(javaCommand, "-Xmx64m", "-Xss1m", "-XX:+UseSerialGC",
        "-XX:TieredStopAtLevel=1", "-XX:-UsePerfData", "-cp", fullPath, "RunTablet", method, failsOn);
    builder.directory(folder.toFile()).redirectErrorStream(true);
    builder.environment().clear();
    Process process = builder.start();
    // The answer comes back on a line that starts with this, so printed text can't be taken for it.
    String mark = UUID.randomUUID().toString();
    try (var in = process.getOutputStream()) {
      in.write((mark + "\n").getBytes(StandardCharsets.UTF_8));
    }
    Thread stop = Thread.ofVirtual().start(() -> {
      try {
        if (!process.waitFor(PROCESS_SECONDS, TimeUnit.SECONDS)) {
          process.descendants().forEach(ProcessHandle::destroyForcibly);
          process.destroyForcibly();
        }
      } catch (InterruptedException e) {
        process.destroyForcibly();
      }
    });
    String text = readAll(process.getInputStream(), mark);
    process.waitFor();
    stop.interrupt();

    int at = text.indexOf(mark);
    String output = at < 0 ? text : text.substring(0, at);
    if (output.length() > MAX_OUTPUT)
      output = output.substring(0, MAX_OUTPUT) + "\n... (the rest was cut off)";
    if (at < 0)
      return process.exitValue() == 137 || process.exitValue() == 143
          ? new Result("timeout", output, "")
          : new Result("error", output, "Your code ended the program early.");
    String[] answer = text.substring(at + mark.length(), Math.max(at + mark.length(), text.lastIndexOf(mark))).strip().split(" ", 2);
    return new Result(answer[0], output, answer.length > 1 ? answer[1] : "");
  }

  /**
   * Reads everything, so the process never blocks, but keeps only the first part and the answer,
   * which is between two marks. Other threads may still be printing when the answer is sent.
   */
  private static String readAll(InputStream in, String mark) throws IOException {
    ByteArrayOutputStream start = new ByteArrayOutputStream();
    String tail = "";
    byte[] buffer = new byte[8192];
    for (int n; (n = in.read(buffer)) > 0; ) {
      if (start.size() <= MAX_OUTPUT * 2) {
        start.write(buffer, 0, n);
      } else if (tail.indexOf(mark) == tail.lastIndexOf(mark)) {
        // One byte is one character here, so that a character split between reads isn't lost.
        tail += new String(buffer, 0, n, StandardCharsets.ISO_8859_1);
        if (!tail.contains(mark) && tail.length() > 4096)
          tail = tail.substring(tail.length() - 4096);
      }
    }
    start.write(tail.getBytes(StandardCharsets.ISO_8859_1));
    return start.toString(StandardCharsets.UTF_8);
  }

  private static Map<String, String> parseForm(String body) {
    Map<String, String> form = new HashMap<>();
    for (String pair : body.split("&")) {
      int at = pair.indexOf('=');
      if (at > 0)
        form.put(URLDecoder.decode(pair.substring(0, at), StandardCharsets.UTF_8),
            URLDecoder.decode(pair.substring(at + 1), StandardCharsets.UTF_8));
    }
    return form;
  }

  private static String json(String text) {
    StringBuilder out = new StringBuilder("\"");
    for (char c : text.toCharArray()) {
      if (c == '"' || c == '\\')
        out.append('\\').append(c);
      else if (c < 0x20 || c > 0x7e)
        out.append(String.format("\\u%04x", (int) c));
      else
        out.append(c);
    }
    return out.append('"').toString();
  }
}
