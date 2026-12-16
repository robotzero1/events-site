<?php

declare(strict_types=1);

namespace EventsSite\Pages;

use EventsSite\Visit;

/**
 * Two quiet checks that turn away what a program sends a form: a field people never see (`website`), which a program
 * fills in, and the time the form was shown, signed with the site's secret so that it cannot be made up, which a
 * person does not answer within seconds. Each form signs for itself (`$form`), so that one form's time does not send
 * another. A page gives a program caught by either the same thank-you as a person and sends nothing, so that it
 * learns nothing from it.
 */
final class QuietChecks
{
    /** The field people never see. */
    public const HONEYPOT = 'website';

    /** The signed time the form was shown. */
    public const SHOWN = 'shown';

    /** Sent sooner than this after the form was shown, it was sent by a program. */
    public const LEAST_SECONDS = 3;

    /** Shown longer ago than this, the form is shown again to be sent afresh. */
    public const MOST_SECONDS = 86400;

    public function __construct(private readonly string $secret, private readonly string $form)
    {
    }

    /** What the form's template is given for the two fields. */
    public function fields(int $now): array
    {
        return ['shown' => $this->signed($now), 'honeypot' => self::HONEYPOT, 'shown_field' => self::SHOWN];
    }

    /** Whether a program sent it: the hidden field filled in, or a time the site did not sign, or one too recent. */
    public function caught(Visit $visit, int $now): bool
    {
        $shownAt = $this->shownAt($visit->field(self::SHOWN));

        return $visit->field(self::HONEYPOT) !== '' || $shownAt === null || $now - $shownAt < self::LEAST_SECONDS;
    }

    /** Whether the form was shown too long ago to be sent as it is. Asked once `caught()` has said no. */
    public function stale(Visit $visit, int $now): bool
    {
        return $now - (int) $this->shownAt($visit->field(self::SHOWN)) > self::MOST_SECONDS;
    }

    /** The time the form is shown, with its signature: `1793000000.ab12…`. */
    private function signed(int $time): string
    {
        return $time . '.' . hash_hmac('sha256', "{$this->form}|{$time}", $this->secret);
    }

    /** When the form was shown, if the time sent with it is one the site signed for this form; null otherwise. */
    private function shownAt(string $signed): ?int
    {
        if (!preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $signed, $parts)) {
            return null;
        }

        return hash_equals(hash_hmac('sha256', "{$this->form}|{$parts[1]}", $this->secret), $parts[2]) ? (int) $parts[1] : null;
    }
}
