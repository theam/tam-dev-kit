<?php

declare(strict_types=1);

namespace Drupal\Tests\dev_kit_sample\Kernel;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Session\SessionConfigurationInterface;
use Drupal\dev_kit_sample\Controller\CoverageGateController;
use Drupal\dev_kit_sample\CoverageGate;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests the routes: who may call them and what they accept.
 *
 * Requests go through the HTTP kernel, so routing, access checks and error
 * responses run as they do for a real request.
 */
#[CoversClass(CoverageGateController::class)]
#[CoversClass(CoverageGate::class)]
#[Group('dev_kit_sample')]
#[RunTestsInSeparateProcesses]
final class CoverageGateRoutesTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['dev_kit_sample', 'system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['dev_kit_sample']);
  }

  /**
   * Reading a verdict needs no account: neither it nor the bar is private.
   */
  public function testVisitorReadsVerdict(): void {
    $response = $this->getVerdict(['lines' => '96.5', 'branches' => '95']);

    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('{"verdict":"PASS","bar":95}', $response->getContent());
  }

  /**
   * A cached verdict is never served for other figures or for another bar.
   */
  public function testVerdictVariesByFiguresAndBar(): void {
    $response = $this->getVerdict(['lines' => '96.5', 'branches' => '95']);

    $this->assertInstanceOf(CacheableJsonResponse::class, $response);
    $cacheability = $response->getCacheableMetadata();
    $this->assertContains('url.query_args:lines', $cacheability->getCacheContexts());
    $this->assertContains('url.query_args:branches', $cacheability->getCacheContexts());
    $this->assertContains('config:' . CoverageGate::SETTINGS, $cacheability->getCacheTags());
  }

  /**
   * Input is validated at the boundary.
   *
   * @param array<string, string> $figures
   *   The query parameters.
   */
  #[DataProvider('providerInvalidFigures')]
  public function testInvalidFiguresAreRefused(array $figures): void {
    $this->assertSame(400, $this->getVerdict($figures)->getStatusCode());
  }

  /**
   * Provides query parameters that are not two percentages.
   *
   * @return array<string, array{array<string, string>}>
   *   The query parameters.
   */
  public static function providerInvalidFigures(): array {
    return [
      'above 100' => [['lines' => '101', 'branches' => '50']],
      'below 0' => [['lines' => '50', 'branches' => '-1']],
      'not a number' => [['lines' => 'most', 'branches' => '50']],
      'missing' => [['lines' => '96']],
    ];
  }

  /**
   * A link or an image cannot change the bar: the route only takes POST.
   */
  public function testGetCannotChangeBar(): void {
    $this->setUpCurrentUser([], ['administer dev kit sample']);

    $response = $this->send(Request::create('/dev-kit-sample/bar', 'GET', ['bar' => '50', '_format' => 'json']));

    $this->assertSame(405, $response->getStatusCode());
    $this->assertSame(95.0, $this->storedBar());
  }

  /**
   * Changing the bar takes a permission.
   */
  public function testAccountWithoutPermissionCannotChangeBar(): void {
    $this->setUpCurrentUser([], ['access content']);

    $this->assertSame(403, $this->postBar(50)->getStatusCode());
    $this->assertSame(95.0, $this->storedBar());
  }

  /**
   * An account with the permission stores a bar, and verdicts follow it.
   */
  public function testAdministratorChangesBar(): void {
    $this->setUpCurrentUser([], ['administer dev kit sample']);

    $response = $this->postBar(80);

    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('{"bar":80}', $response->getContent());
    $this->assertSame(80.0, $this->storedBar());
    $this->assertSame('{"verdict":"PASS","bar":80}', $this->getVerdict(['lines' => '85', 'branches' => '80'])->getContent());
  }

  /**
   * An administrator's input is validated like anyone else's.
   */
  public function testBarAbove100IsRefused(): void {
    $this->setUpCurrentUser([], ['administer dev kit sample']);

    $this->assertSame(400, $this->postBar(150)->getStatusCode());
    $this->assertSame(95.0, $this->storedBar());
  }

  /**
   * A browser session proves where the request comes from with a CSRF token.
   */
  public function testSessionWithoutCsrfTokenCannotChangeBar(): void {
    $this->setUpCurrentUser([], ['administer dev kit sample']);
    $session = $this->container->get(SessionConfigurationInterface::class)->getOptions(Request::create('/'));

    $response = $this->postBar(80, [$session['name'] => 'a-session']);

    $this->assertSame(403, $response->getStatusCode());
    $this->assertSame(95.0, $this->storedBar());
  }

  /**
   * Requests a verdict.
   *
   * @param array<string, string> $figures
   *   The query parameters.
   */
  private function getVerdict(array $figures): Response {
    return $this->send(Request::create('/dev-kit-sample/verdict', 'GET', $figures + ['_format' => 'json']));
  }

  /**
   * Asks for another bar.
   *
   * @param int $bar
   *   The bar, in percent.
   * @param array<string, string> $cookies
   *   The cookies of the request.
   */
  private function postBar(int $bar, array $cookies = []): Response {
    return $this->send(Request::create('/dev-kit-sample/bar?_format=json', 'POST', [], $cookies, [], [
      'CONTENT_TYPE' => 'application/json',
    ], json_encode(['bar' => $bar], JSON_THROW_ON_ERROR)));
  }

  /**
   * Sends a request through the HTTP kernel.
   */
  private function send(Request $request): Response {
    return $this->container->get('http_kernel')->handle($request);
  }

  /**
   * The bar in configuration.
   */
  private function storedBar(): mixed {
    return $this->config(CoverageGate::SETTINGS)->get('bar');
  }

}
