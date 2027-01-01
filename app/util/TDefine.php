<?php

namespace util;

trait TDefine
{
  /**
   * @ignore
   **/
  public function define($definitionFn) {
    $definitionFn($this);
    return $this;
  }
}
