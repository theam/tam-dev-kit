<?php

declare(strict_types=1);

namespace Drupal\dev_kit_sample;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Tells whether a file's coverage meets the bar.
 */
final readonly class CoverageGate {

  /**
   * The configuration object that holds the bar.
   */
  public const string SETTINGS = 'dev_kit_sample.settings';

  public function __construct(
    private ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * The bar in force, in percent.
   */
  public function bar(): float {
    return (float) $this->configFactory->get(self::SETTINGS)->get('bar');
  }

  /**
   * Compares coverage with the bar. Lines are reported first.
   *
   * @param float $lines
   *   Line coverage, 0 to 100.
   * @param float $branches
   *   Branch coverage, 0 to 100.
   *
   * @return string
   *   PASS, FAIL_LINES or FAIL_BRANCHES.
   */
  public function verdict(float $lines, float $branches): string {
    $bar = $this->bar();

    if ($lines < $bar) {
      return 'FAIL_LINES';
    }

    return $branches < $bar ? 'FAIL_BRANCHES' : 'PASS';
  }

}
