<?php

declare(strict_types=1);

namespace Drupal\Tests\dev_kit_sample\Unit;

use Drupal\dev_kit_sample\CoverageGate;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the verdict the gate gives.
 */
#[CoversClass(CoverageGate::class)]
#[Group('dev_kit_sample')]
final class CoverageGateTest extends UnitTestCase {

  /**
   * Lines are reported first, as in the kit's own table.
   */
  #[DataProvider('providerVerdict')]
  public function testVerdict(float $lines, float $branches, string $expected): void {
    $this->assertSame($expected, $this->gateWithBar(95.0)->verdict($lines, $branches));
  }

  /**
   * Provides coverage figures and the verdict they get with a bar of 95.
   *
   * @return array<string, array{float, float, string}>
   *   The lines, the branches and the verdict.
   */
  public static function providerVerdict(): array {
    return [
      'both at the bar' => [95.0, 95.0, 'PASS'],
      'lines below the bar' => [94.9, 100.0, 'FAIL_LINES'],
      'branches below the bar' => [96.0, 90.0, 'FAIL_BRANCHES'],
      'both below the bar' => [10.0, 10.0, 'FAIL_LINES'],
    ];
  }

  /**
   * A site stores its own bar in configuration.
   */
  public function testStoredBarMovesThreshold(): void {
    $gate = $this->gateWithBar(80.0);

    $this->assertSame('PASS', $gate->verdict(85.0, 80.0));
    $this->assertSame('FAIL_LINES', $gate->verdict(79.9, 100.0));
  }

  /**
   * Builds a gate on a site that stores the given bar.
   */
  private function gateWithBar(float $bar): CoverageGate {
    return new CoverageGate($this->getConfigFactoryStub([
      CoverageGate::SETTINGS => ['bar' => $bar],
    ]));
  }

}
