import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.io.PrintStream;
import java.lang.reflect.InvocationTargetException;
import java.lang.reflect.Method;
import java.lang.reflect.Modifier;
import java.util.Arrays;
import java.util.stream.Collectors;

/** Runs one method of the player's Tablet class in a process of its own. Started by JavaRunner. */
public class RunTablet {

  private static final long LIMIT_MILLIS = 2000;

  public static void main(String[] args) throws Exception {
    String mark = new BufferedReader(new InputStreamReader(System.in)).readLine();
    PrintStream out = System.out;
    String methodName = args[0];
    String[] failsOn = args.length > 1 ? args[1].split(",") : new String[0];

    Thread limit = new Thread(() -> {
      try {
        Thread.sleep(LIMIT_MILLIS);
        answer(out, mark, "timeout");
      } catch (InterruptedException e) {
        // finished in time
      }
    });
    limit.setDaemon(true);
    limit.start();
    Runtime.getRuntime().addShutdownHook(new Thread(RunTablet::stopPrograms));

    Class<?> tabletClass = Class.forName("Tablet");
    Method method = null;
    for (Method candidate : tabletClass.getDeclaredMethods())
      if (candidate.getName().equals(methodName) && candidate.getParameterCount() == 0)
        method = candidate;
    if (method == null || methodName.endsWith("__"))
      answer(out, mark, "no_method " + Arrays.stream(tabletClass.getDeclaredMethods())
          .filter(m -> !m.getName().contains("__") && !m.getName().contains("$") && !Modifier.isPrivate(m.getModifiers()))
          .map(m -> m.getName() + "()").sorted().distinct().collect(Collectors.joining(", ")));

    try {
      Object tablet = tabletClass.getConstructor().newInstance();
      method.setAccessible(true);
      Object returned = method.invoke(tablet);
      if (returned != null)
        out.println(returned);
      boolean solved = (boolean) tabletClass.getMethod("isSolved__").invoke(tablet);
      answer(out, mark, solved ? "solved" : "unsolved");
    } catch (InvocationTargetException e) {
      Throwable cause = e.getCause();
      answer(out, mark, Arrays.asList(failsOn).contains(cause.getClass().getSimpleName())
          ? "unsolved" : "error " + describe(cause));
    }
  }

  private static String describe(Throwable problem) {
    for (StackTraceElement frame : problem.getStackTrace())
      if (frame.getClassName().equals("Tablet"))
        return problem + "\n  on line " + frame.getLineNumber() + " of your tablet, in " + frame.getMethodName() + "()";
    return problem.toString();
  }

  private static synchronized void answer(PrintStream out, String mark, String answer) {
    stopPrograms();
    out.print("\n" + mark + answer + "\n" + mark);
    out.flush();
    Runtime.getRuntime().halt(0);
  }

  /** Stops any programs that the player's code started. */
  private static void stopPrograms() {
    ProcessHandle.current().descendants().forEach(ProcessHandle::destroyForcibly);
  }
}
