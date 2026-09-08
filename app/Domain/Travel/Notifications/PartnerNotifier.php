<?php

namespace App\Domain\Travel\Notifications;

use App\Models\QuoteResponse;

/**
 * Telling an agency a request is waiting for them.
 *
 * An interface because the channel is not the point. The old application
 * pushed to Telegram and fell back to email; both are delivery, and the
 * marketplace's rules must not depend on which one worked. A response row and
 * its token are created before any of this is attempted, so the link an agency
 * would follow exists whether or not the notification got through - a failed
 * delivery is a retry against a response that is already there, never a second
 * conversation.
 *
 * Returns whether it believes the message was delivered, so a caller can fall
 * back to another channel rather than assume.
 */
interface PartnerNotifier
{
    public function notify(QuoteResponse $response): bool;
}
