<?php

namespace App\Http\Middleware;

use App\Models\Dealer;
use App\Models\User;
use App\Tenancy\DealerContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveDealerContext
{
    public function __construct(private readonly DealerContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $dealer = $user->dealer;

        abort_unless($dealer instanceof Dealer, 403, 'Your account is not linked to an available dealer.');

        $this->context->set($dealer);

        try {
            return app(RecordDealerRequestErrors::class)->handle($request, $next);
        } finally {
            $this->context->clear();
        }
    }
}
