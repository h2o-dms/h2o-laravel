<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class RecordDealerRequestErrors
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $code = match (true) {
                $exception instanceof ValidationException => 422,
                $exception instanceof AuthorizationException => $exception->status() ?? 403,
                $exception instanceof ModelNotFoundException => 404,
                $exception instanceof HttpResponseException => $exception->getResponse()->getStatusCode(),
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };
            $this->record($request, $code);
            throw $exception;
        }

        $code = $response->getStatusCode();
        // Laravel's routing pipeline can render validation exceptions before returning
        // through this middleware. Web forms then receive a redirect with newly flashed errors.
        if ($response->isRedirection() && ! in_array($request->method(), ['GET', 'HEAD'], true)
            && $request->hasSession() && in_array('errors', $request->session()->get('_flash.new', []), true)
            && $request->session()->get('errors')?->any()) {
            $code = 422;
        }
        $this->record($request, $code);

        return $response;
    }

    private function record(Request $request, int $code): void
    {
        if ($code < 400 || ! $request->user()?->dealer_id) {
            return;
        }

        try {
            if (! Schema::hasTable('error_logs')) {
                return;
            }
            // Never persist submitted values, query strings, exception messages or traces here.
            $message = match (true) {
                $code === 422 => 'The submitted information could not be validated.',
                $code >= 500 => 'The request could not be completed because of a system error.',
                default => 'The request could not be completed (HTTP '.$code.').',
            };
            DB::table('error_logs')->insert([
                'public_id' => (string) Str::uuid(), 'code' => $code, 'date' => now('UTC'),
                'dealer_id' => $request->user()->dealer_id, 'user_id' => $request->user()->getKey(),
                'user_name' => $request->user()->name, 'section' => 'rebuild',
                'subsection' => Str::limit((string) $request->route()?->getName(), 120, ''),
                'method' => $request->method(),
                // Route patterns identify the screen without storing names, tokens or record IDs.
                'uri' => Str::limit((string) $request->route()?->uri(), 500, ''),
                'message' => $message, 'public_message' => $message,
            ]);
        } catch (Throwable) {
            // Observability must not replace the original response if the database is unavailable.
            Log::warning('Unable to record dealer request error statistics.');
        }
    }
}
