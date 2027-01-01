package puzzles;

public class Bed {

  enum Feel { TOO_SOFT, TOO_HARD, JUST_RIGHT }

  private final Feel feel;
  private boolean sleptIn = false;

  Bed(Feel feel) {
    this.feel = feel;
  }

  public boolean isTooSoft() {
    return feel == Feel.TOO_SOFT;
  }

  public boolean isTooHard() {
    return feel == Feel.TOO_HARD;
  }

  boolean isSleptIn() {
    return sleptIn;
  }

  void sleepIn() {
    sleptIn = true;
    if (isTooSoft())
      System.out.println("This bed is too soft!  You sink into it and can't get comfortable.");
    else if (isTooHard())
      System.out.println("This bed is too hard!  It's like lying on a rock.");
  }
}
