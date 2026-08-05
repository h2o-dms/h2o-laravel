<?php

namespace Tests\Unit;

use App\Http\Middleware\ResolveDealerContext;
use App\Models\Dealer;
use App\Models\User;
use App\Tenancy\DealerContext;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class ResolveDealerContextTest extends TestCase
{
    public function test_it_resolves_the_users_dealer_for_the_request_only(): void
    {
        $dealer = new Dealer;
        $dealer->setAttribute('id', 6);

        $user = new User;
        $user->setRelation('dealer', $dealer);

        $request = Request::create('/app');
        $request->setUserResolver(fn (): User => $user);

        $context = new DealerContext;
        $middleware = new ResolveDealerContext($context);

        $response = $middleware->handle($request, function () use ($context): Response {
            self::assertSame(6, $context->id());

            return new Response;
        });

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($context->hasDealer());
    }
}
