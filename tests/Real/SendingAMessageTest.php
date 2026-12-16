<?php

declare(strict_types=1);

namespace EventsSite\Tests\Real;

use EventsSite\Api\Refused;
use EventsSite\Language;
use EventsSite\Standalone\CurlApi;
use EventsSite\Tests\Support\SavedApi;
use PHPUnit\Framework\TestCase;

/**
 * A Message sent to the real API as the Contact page sends one, which no saved answer can show: taken, and refused
 * for each field it lacks. Run against the API in its known state, which this adds to.
 */
final class SendingAMessageTest extends TestCase
{
    private function api(): CurlApi
    {
        return new CurlApi(getenv('EVENTS_API') ?: $this->markTestSkipped('EVENTS_API is not set: run this through bin/with-local-api.php.'), seconds: 30);
    }

    public function test_a_message_is_taken_as_the_saved_api_takes_one(): void
    {
        $answer = $this->api()->post('/messages', ['name' => 'A real check', 'email' => 'check@example.com', 'message' => "A real check of the Contact page.\n\nTwo paragraphs."], [], Language::En, '127.0.0.1');

        $this->assertSame(SavedApi::TAKEN_MESSAGE, $answer);
    }

    public function test_one_with_every_field_empty_is_refused_for_each_as_the_page_sends_it(): void
    {
        try {
            $this->api()->post('/messages', ['name' => '', 'email' => 'not an address', 'message' => ''], [], Language::En, '127.0.0.1');
            $this->fail('It was taken.');
        } catch (Refused $refused) {
            $this->assertSame(422, $refused->status);
            $fields = array_keys($refused->fields);
            sort($fields);
            $this->assertSame(['email', 'message', 'name'], $fields);
        }
    }
}
