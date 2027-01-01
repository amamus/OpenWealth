<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Http\Router;
use OpenWealth\Tests\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testRouterDispatchesExplicitMethodAndPath(): void
    {
        $router = new Router();
        $seen = [];
        $router->add('GET', '/alpha', static function (Request $request) use (&$seen): Response {
            $seen[] = ['GET', $request->path()];
            return new Response(200, [], 'alpha-get');
        });
        $router->add('POST', '/alpha', static function (Request $request) use (&$seen): Response {
            $seen[] = ['POST', $request->path()];
            return new Response(201, [], 'alpha-post');
        });
        $router->add('get', '/beta', static fn(Request $request): Response => new Response(200, [], 'beta'));

        $response = $router->dispatch($this->request('GET', '/alpha'));
        $this->assertSame(200, $response->status());
        $this->assertSame('alpha-get', $response->body());

        $response = $router->dispatch($this->request('POST', '/alpha'));
        $this->assertSame(201, $response->status());
        $this->assertSame('alpha-post', $response->body());

        // Method names are normalised case-insensitively on registration.
        $response = $router->dispatch($this->request('GET', '/beta'));
        $this->assertSame(200, $response->status());
        $this->assertSame('beta', $response->body());

        $this->assertSame([['GET', '/alpha'], ['POST', '/alpha']], $seen);
    }

    public function testUnknownRouteReturns404AndWrongMethodReturns405(): void
    {
        $router = new Router();
        $calls = 0;
        $router->add('GET', '/alpha', static function (Request $request) use (&$calls): Response {
            $calls++;
            return new Response(200, [], 'ok');
        });

        $response = $router->dispatch($this->request('GET', '/nope'));
        $this->assertSame(404, $response->status());
        $this->assertSame('http.not_found', $this->errorCode($response));
        $this->assertSame(0, $calls, 'unknown path must not invoke any handler');

        $response = $router->dispatch($this->request('POST', '/alpha'));
        $this->assertSame(405, $response->status());
        $this->assertSame('http.method_not_allowed', $this->errorCode($response));
        $this->assertSame('GET', $response->headers()['Allow'] ?? null, '405 must advertise the allowed methods');
        $this->assertSame(0, $calls, 'wrong method must not invoke any handler');

        // Unknown method on an unknown path is still a 404 (path matching first).
        $response = $router->dispatch($this->request('DELETE', '/nope'));
        $this->assertSame(404, $response->status());
        $this->assertSame(0, $calls);
    }

    public function testBeforeHandlerHookRunsAfterMatchingAndBeforeController(): void
    {
        $router = new Router();
        $controllerCalls = 0;
        $hookCalls = 0;
        $router->add('POST', '/work', static function (Request $request) use (&$controllerCalls): Response {
            $controllerCalls++;
            return new Response(200, [], 'done');
        });

        // Hook returns a Response: it short-circuits before the controller.
        $response = $router->dispatch(
            $this->request('POST', '/work'),
            static function (Request $request) use (&$hookCalls): Response {
                $hookCalls++;
                return new Response(403, [], 'hook-rejected');
            }
        );
        $this->assertSame(403, $response->status());
        $this->assertSame('hook-rejected', $response->body());
        $this->assertSame(1, $hookCalls);
        $this->assertSame(0, $controllerCalls, 'hook response must prevent controller invocation');

        // Hook returns null: the controller runs.
        $response = $router->dispatch(
            $this->request('POST', '/work'),
            static function (Request $request) use (&$hookCalls): ?Response {
                $hookCalls++;
                return null;
            }
        );
        $this->assertSame(200, $response->status());
        $this->assertSame(2, $hookCalls);
        $this->assertSame(1, $controllerCalls);

        // Route matching happens first: the hook never runs for unknown paths.
        $response = $router->dispatch(
            $this->request('POST', '/unknown'),
            static function (Request $request) use (&$hookCalls): ?Response {
                $hookCalls++;
                return null;
            }
        );
        $this->assertSame(404, $response->status());
        $this->assertSame(2, $hookCalls, 'hook must not run when no route matched');
        $this->assertSame(1, $controllerCalls);
    }

    public function testHandlerMustReturnAResponse(): void
    {
        $router = new Router();
        $router->add('GET', '/broken', static fn(Request $request): string => 'not-a-response');
        $request = $this->request('GET', '/broken');
        $this->assertThrows(
            static fn() => $router->dispatch($request),
            \UnexpectedValueException::class
        );
    }

    /**
     * Fix round 2 (Important 6 / ADR-0011): route classification comes from
     * explicit MATCHED-ROUTE metadata passed to the before-handler hook —
     * never from path patterns. Unknown paths and wrong methods never reach
     * the hook, so they are never classified as calculation routes.
     */
    public function testMatchedRouteMetadataReachesTheHookAndUnknownRoutesNeverDo(): void
    {
        $router = new Router();
        $extractor = new class implements \OpenWealth\Http\WorkDescriptorExtractor {
            public function extract(Request $request): ?array
            {
                return [['term_months' => 12]];
            }
        };
        $calculation = \OpenWealth\Http\RouteWorkload::calculation($extractor);
        $nonCalculation = \OpenWealth\Http\RouteWorkload::nonCalculation();

        $router->add('POST', '/calc', static fn(Request $request): Response => new Response(200, [], 'calc'), $calculation);
        $router->add('GET', '/', static fn(Request $request): Response => new Response(200, [], 'home'), $nonCalculation);
        // Recorded contract correction (fix round 3, Risk B / ADR-0011
        // amendment): omitted metadata now defaults to UNCLASSIFIED (a
        // distinct fail-closed state), not non-calculation.
        $router->add('GET', '/legacy', static fn(Request $request): Response => new Response(200, [], 'legacy'));

        $seen = [];
        $hook = static function (Request $request, ?\OpenWealth\Http\RouteWorkload $workload = null) use (&$seen): ?Response {
            $seen[] = [$request->method() . ' ' . $request->path(), $workload];
            return null;
        };

        $response = $router->dispatch($this->request('POST', '/calc'), $hook);
        $this->assertSame(200, $response->status());
        $this->assertSame($calculation, $seen[0][1], 'the matched calculation metadata must reach the hook');
        $this->assertTrue($seen[0][1]->isCalculation());
        $this->assertSame($extractor, $seen[0][1]->extractor());

        $response = $router->dispatch($this->request('GET', '/'), $hook);
        $this->assertSame(200, $response->status());
        $this->assertSame($nonCalculation, $seen[1][1]);
        $this->assertFalse($seen[1][1]->isCalculation());

        $response = $router->dispatch($this->request('GET', '/legacy'), $hook);
        $this->assertSame(200, $response->status());
        $this->assertTrue($seen[2][1]->isUnclassified(), 'omitted metadata must default to the distinct unclassified state (fix round 3, Risk B)');
        $this->assertFalse($seen[2][1]->isCalculation());

        // Unknown path: 404 before the hook — never classified.
        $response = $router->dispatch($this->request('POST', '/missing'), $hook);
        $this->assertSame(404, $response->status());
        $this->assertCount(3, $seen, 'unknown routes must never reach the hook (never classified)');

        // Wrong method on a known path: 405 before the hook — never classified.
        $response = $router->dispatch($this->request('PUT', '/'), $hook);
        $this->assertSame(405, $response->status());
        $this->assertCount(3, $seen, 'wrong-method requests must never reach the hook');
    }

    /**
     * Fix round 3 (Risk B): legacy DIRECT Router dispatch without the
     * production validation hook remains compatible (the handler runs), while
     * the metadata itself is unclassified — the kernel always wires the
     * production hook, so this compatibility cannot weaken the kernel.
     * Pinned here so neither behavior regresses silently.
     */
    public function testOmittedMetadataIsUnclassifiedAndLegacyDirectDispatchRemainsCompatible(): void
    {
        $router = new Router();
        $calls = 0;
        $router->add('GET', '/legacy', static function (Request $request) use (&$calls): Response {
            $calls++;
            return new Response(200, [], 'legacy-ok');
        });

        // With the production-style hook: the hook receives the unclassified
        // metadata (the production validator rejects it — see pipeline test).
        $seen = null;
        $response = $router->dispatch(
            $this->request('GET', '/legacy'),
            static function (Request $request, ?\OpenWealth\Http\RouteWorkload $workload = null) use (&$seen): ?Response {
                $seen = $workload;
                return null;
            }
        );
        $this->assertSame(200, $response->status());
        $this->assertTrue($seen instanceof \OpenWealth\Http\RouteWorkload);
        $this->assertTrue($seen->isUnclassified(), 'omitted metadata must be unclassified, not non-calculation');
        $this->assertFalse($seen->isCalculation());
        $this->assertSame(1, $calls);

        // Legacy direct dispatch WITHOUT any hook: the handler still runs
        // (backward compatibility; the kernel never dispatches without its
        // production validation hook).
        $response = $router->dispatch($this->request('GET', '/legacy'));
        $this->assertSame(200, $response->status());
        $this->assertSame('legacy-ok', $response->body());
        $this->assertSame(2, $calls, 'legacy direct dispatch without a hook must remain compatible');
    }

    private function request(string $method, string $path): Request
    {
        return Request::fromGlobals(['REQUEST_METHOD' => $method, 'REQUEST_URI' => $path], [], [], '');
    }

    private function errorCode(Response $response): ?string
    {
        $decoded = json_decode($response->body(), true);
        return is_array($decoded) ? ($decoded['error']['code'] ?? null) : null;
    }
}
