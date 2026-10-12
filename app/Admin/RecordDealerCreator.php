<?php

namespace App\Admin;

use App\Models\AppliedCost;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Part;
use App\Models\Quote;
use App\Models\Vehicle;
use App\Tenancy\DealerContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RecordDealerCreator
{
    public const MODULES = [
        Vehicle::class => 'vehicles', JobCard::class => 'job_cards',
        Part::class => 'parts', Cost::class => 'costs', AppliedCost::class => 'applied_costs',
        Contact::class => 'contacts', Lead::class => 'leads', Quote::class => 'quotes',
    ];

    public function created(Model $record): void
    {
        if ($record instanceof JobCard && preg_match('/^Automations?(?:\s*:|$)/i', (string) $record->created_by)) {
            return;
        }
        // Only interactive dealer requests have an actor. Imports and background jobs do not.
        $context = app(DealerContext::class);
        $actor = Auth::guard('web')->user();
        if (! $context->hasDealer() || ! $actor || ! request()->is('app/*')
            || (int) $actor->dealer_id !== $context->id()
            || (int) $record->dealer_id !== $context->id()
            || ! Schema::hasTable('dealer_record_creators')) {
            return;
        }

        // The insert uses the business transaction; a rollback also removes this attribution.
        DB::table('dealer_record_creators')->insertOrIgnore([
            'dealer_id' => $context->id(), 'user_id' => $actor->getKey(),
            'module' => self::MODULES[$record::class], 'record_id' => $record->getKey(),
            'created_at' => now('UTC'),
        ]);
    }
}
