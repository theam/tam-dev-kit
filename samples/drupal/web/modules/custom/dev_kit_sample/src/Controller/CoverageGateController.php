<?php

declare(strict_types=1);

namespace Drupal\dev_kit_sample\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\dev_kit_sample\CoverageGate;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Exposes the gate as JSON.
 */
final class CoverageGateController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private readonly CoverageGate $gate,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Gives the verdict on two coverage figures.
   */
  public function readVerdict(Request $request): CacheableJsonResponse {
    $response = new CacheableJsonResponse([
      'verdict' => $this->gate->verdict(
        self::percentage('lines', $request->query->get('lines')),
        self::percentage('branches', $request->query->get('branches')),
      ),
      'bar' => $this->gate->bar(),
    ]);

    // Without this, a cached verdict is served for other figures, or outlives
    // a change of the bar.
    $response->addCacheableDependency((new CacheableMetadata())->setCacheContexts([
      'url.query_args:lines',
      'url.query_args:branches',
    ]));
    $response->addCacheableDependency($this->configFactory->get(CoverageGate::SETTINGS));

    return $response;
  }

  /**
   * Stores another bar.
   */
  public function storeBar(Request $request): JsonResponse {
    $this->configFactory
      ->getEditable(CoverageGate::SETTINGS)
      ->set('bar', self::percentage('bar', $request->getPayload()->get('bar')))
      ->save();

    return new JsonResponse(['bar' => $this->gate->bar()]);
  }

  /**
   * Checks that a value of the request is a percentage.
   *
   * @param string $name
   *   The name of the value.
   * @param mixed $value
   *   The value received, or NULL if it is missing.
   *
   * @return float
   *   The value, from 0 to 100.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\BadRequestHttpException
   *   If the value is missing or is not a percentage.
   */
  private static function percentage(string $name, mixed $value): float {
    $percentage = filter_var($value, FILTER_VALIDATE_FLOAT, [
      'options' => ['min_range' => 0, 'max_range' => 100],
    ]);

    if ($percentage === FALSE) {
      throw new BadRequestHttpException(sprintf('"%s" must be a number from 0 to 100.', $name));
    }

    return $percentage;
  }

}
