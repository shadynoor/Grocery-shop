<?php
declare(strict_types=1);

namespace App\Config;

final class DotEnv {
  public static function load(string $path): void {
    if (!is_file($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
      if ($line[0] === '#') continue;
      $pos = strpos($line, '=');
      if ($pos === false) continue;
      $key = trim(substr($line, 0, $pos));
      $val = trim(substr($line, $pos + 1));
      if ($key !== '') putenv($key.'='.$val);
    }
  }
}
