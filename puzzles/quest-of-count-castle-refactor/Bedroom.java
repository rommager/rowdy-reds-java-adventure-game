package puzzles;

import java.util.ArrayList;
import java.util.Collections;
import java.util.List;

/** Three beds in a new order each time. Only sleeping in the right one, and no other, solves it. */
public class Bedroom {

  private final Bed[] beds;

  public Bedroom() {
    List<Bed> list = new ArrayList<Bed>();
    for (Bed.Feel feel : Bed.Feel.values())
      list.add(new Bed(feel));
    Collections.shuffle(list);
    beds = list.toArray(new Bed[0]);
  }

  public Bed[] getBeds() {
    return beds.clone();
  }

  public boolean isSleptInJustRight() {
    for (Bed bed : beds) {
      boolean justRight = !bed.isTooSoft() && !bed.isTooHard();
      if (bed.isSleptIn() != justRight)
        return false;
    }
    return true;
  }
}
