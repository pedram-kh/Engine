<?php

declare(strict_types=1);

namespace App\Core\Tenancy;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PL-7.1: thrown by the editor wall. A plain 404 to the client, rendered exactly like the non-member 404 of
 * {@see SetTenancyFromAgencyRoute} (same class family, same empty message), so nothing tells an editor that the route or the ids exist.
 * Its own class only so a test running without exception handling can tell the wall's refusal from a binding's 404.
 */
final class EditorRouteRefused extends NotFoundHttpException {}
