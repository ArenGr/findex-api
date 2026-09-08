<?php

namespace App\Domain\Travel\Notifications;

use App\Models\QuoteResponse;
use Illuminate\Support\Facades\Log;

/**
 * Records the notification instead of sending it.
 *
 * The default until the Telegram and mail integrations are migrated. It is
 * deliberately not a silent no-op: the marketplace's loop is complete without
 * it - the response exists, the token works, the agency can answer from a link
 * - and what is missing is only the push that tells them to look. Writing that
 * to the log makes the gap visible rather than making it look like everything
 * worked.
 *
 * Reports false, because nothing was actually delivered. A caller that falls
 * back on failure will do so, which is the correct behaviour to exercise.
 */
class LogPartnerNotifier implements PartnerNotifier
{
    public function notify(QuoteResponse $response): bool
    {
        Log::info('Travel partner notification pending a delivery channel', [
            'quote_request_id' => $response->quote_request_id,
            'organization_id' => $response->organization_id,
            'response_id' => $response->id,
        ]);

        return false;
    }
}
