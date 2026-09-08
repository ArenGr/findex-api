<?php

namespace Tests\Unit\Domain\Insurance;

use App\Domain\Insurance\Data\MarketQuoteDetails;
use App\Domain\Insurance\Data\QuoteIdentity;
use LogicException;
use Tests\TestCase;

/**
 * The values that must never be written down.
 *
 * An owner's ID number and a bank account number are carried for the length of
 * one call and go no further. These tests exist because every one of the
 * escape routes below is something that happens by accident: somebody adds a
 * Log line with the object in the context, somebody queues the call to make
 * the page faster, somebody dd()s while debugging.
 */
class SensitiveValueTest extends TestCase
{
    private function identity(): QuoteIdentity
    {
        return new QuoteIdentity('12ab345', 'AN0123456');
    }

    private function details(): MarketQuoteDetails
    {
        return new MarketQuoteDetails('+37410000000', 'aram@example.com', '1234567890123');
    }

    /**
     * The one that matters most. serialize() is what a queued job's payload is
     * built from, and that payload is written to the jobs table in plain text.
     * Throwing means "let's do this in the background" is caught while
     * somebody is writing it.
     */
    public function test_these_values_refuse_to_be_serialized(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/must not be serialized/');

        serialize($this->identity());
    }

    public function test_the_market_details_refuse_too(): void
    {
        $this->expectException(LogicException::class);

        serialize($this->details());
    }

    /**
     * A job carrying one of these fails to serialize rather than writing it to
     * the jobs table - which is the case that actually matters, since a value
     * nested inside a job is exactly how it would get there.
     *
     * Uses a named class: PHP refuses to serialize an anonymous one for its
     * own reasons, which would make this pass without proving anything.
     */
    public function test_a_job_carrying_one_cannot_be_serialized(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/must not be serialized/');

        serialize(new JobCarryingAnIdentity($this->identity()));
    }

    public function test_json_encoding_yields_nothing_useful(): void
    {
        $encoded = json_encode(['identity' => $this->identity(), 'details' => $this->details()]);

        $this->assertStringNotContainsString('AN0123456', $encoded);
        $this->assertStringNotContainsString('1234567890123', $encoded);
        $this->assertStringContainsString('[redacted]', $encoded);
    }

    /** dd(), var_dump(), and a Log call with this in the context array. */
    public function test_dumping_yields_nothing_useful(): void
    {
        $dumped = print_r($this->details()->__debugInfo(), true);

        $this->assertStringNotContainsString('1234567890123', $dumped);
        $this->assertStringNotContainsString('aram@example.com', $dumped);
    }

    public function test_interpolating_into_a_message_yields_nothing_useful(): void
    {
        $this->assertSame('[redacted]', (string) $this->identity());
        $this->assertStringNotContainsString('AN0123456', "id: {$this->identity()}");
    }

    /**
     * The Bureau rejects a lower-cased plate outright, and its own form
     * quietly upper-cases as you type - so the canonical form is made the only
     * form that exists here.
     */
    public function test_a_plate_and_an_id_are_normalised_on_the_way_in(): void
    {
        $identity = new QuoteIdentity('  12ab345 ', ' an0123456 ');

        $this->assertSame('12AB345', $identity->plateNumber);
        $this->assertSame('AN0123456', $identity->idNumber);
    }

    /**
     * A cache keyed on plates and ID numbers is a database of plates and ID
     * numbers, sitting somewhere nobody thinks of as a database.
     */
    public function test_the_cache_key_is_a_digest_not_the_values(): void
    {
        $digest = $this->identity()->cacheDigest(12);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $digest);
        $this->assertStringNotContainsString('AN0123456', $digest);
        $this->assertStringNotContainsString('12AB345', $digest);
    }

    public function test_the_same_vehicle_and_term_share_a_key_and_a_different_term_does_not(): void
    {
        $this->assertSame($this->identity()->cacheDigest(12), $this->identity()->cacheDigest(12));
        $this->assertNotSame($this->identity()->cacheDigest(12), $this->identity()->cacheDigest(6));
    }
}

/** A stand-in for a queued job that made the mistake of carrying one. */
final class JobCarryingAnIdentity
{
    public function __construct(public QuoteIdentity $identity) {}
}
