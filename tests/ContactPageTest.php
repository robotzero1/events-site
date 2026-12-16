<?php

declare(strict_types=1);

namespace EventsSite\Tests;

use EventsSite\Api\ApiFailed;
use EventsSite\Api\Refused;
use EventsSite\Tests\Support\Browsing;
use EventsSite\Tests\Support\SavedApi;
use PHPUnit\Framework\TestCase;

/**
 * Writing to the site. A form sent is never captured from the API, sending one changing what it holds: the saved API
 * takes it as the API takes a Message, and the real check sends one to the real API.
 */
final class ContactPageTest extends TestCase
{
    use Browsing;

    private const WRITTEN = ['name' => 'Rosa Molina', 'email' => 'rosa@example.com', 'message' => "Our walking group would like to be listed.\n\nHow do we do it?"];

    protected function setUp(): void
    {
        $this->setUpBrowsing();
    }

    /** The form as shown now, and the time it says it was shown, signed. */
    private function shown(string $path = '/en/contact'): string
    {
        return $this->attribute($this->page($this->visit($path)), '//input[@name="shown"]/@value');
    }

    /** A form shown at noon and sent a minute later, as a person does. */
    private function sendAsAPerson(array $form, string $path = '/en/contact')
    {
        $form += ['shown' => $this->shown($path)];
        $this->time = '12:01';

        return $this->send($path, $form);
    }

    public function test_the_form(): void
    {
        $response = $this->visit('/en/contact');
        $page = $this->page($response);

        $this->assertSame(200, $response->status);
        $this->assertSame('Write to us', $this->text($page, '//main//h1'));
        $this->assertSame('/en/contact', $this->attribute($page, '//form[@class="contact-form"]/@action'));
        $this->assertSame('post', $this->attribute($page, '//form[@class="contact-form"]/@method'));
        $this->assertSame(['name', 'email', 'message', 'website', 'shown'], array_map(fn ($field) => $field->getAttribute('name'), iterator_to_array($page->query('//form[@class="contact-form"]//*[@name]'))));
        foreach (['name', 'email', 'message'] as $field) {
            $this->assertSame(1, $page->query("//*[@name='{$field}'][@required]")->length, "{$field} is not required.");
        }
        $this->assertSame('-1', $this->attribute($page, '//input[@name="website"]/@tabindex'));
        $this->assertSame('true', $this->attribute($page, '//input[@name="website"]/parent::div/@aria-hidden'));
        // Nobody's address is on it.
        $this->assertDoesNotMatchRegularExpression('/mailto:|@[a-z0-9-]+\.[a-z]/i', (string) $page->document->saveHTML($page->query('//main')->item(0)));
    }

    public function test_the_form_in_spanish(): void
    {
        $page = $this->page($this->visit('/es/contacto'));

        $this->assertSame('Escríbenos', $this->text($page, '//main//h1'));
        $this->assertSame('/es/contacto', $this->attribute($page, '//form[@class="contact-form"]/@action'));
        $this->assertSame('/en/contact', $this->attribute($page, '//a[@hreflang="en"]/@href'));
    }

    public function test_a_message_is_sent_on_and_the_visitor_thanked(): void
    {
        $response = $this->sendAsAPerson(['name' => '  Rosa Molina ', 'email' => ' rosa@example.com', 'message' => "  Our walking group would like to be listed.\n\nHow do we do it?  "]);

        $this->assertSame(303, $response->status);
        $this->assertSame('/en/contact?sent=1', $response->headers['Location']);
        $this->assertCount(1, $this->api->sent);
        $this->assertSame('/messages', $this->api->sent[0]['path']);
        $this->assertSame(self::WRITTEN, $this->api->sent[0]['fields']);
        $this->assertSame([], $this->api->sent[0]['files']);
        $this->assertSame('en', $this->api->sent[0]['language']->value);
        $this->assertSame('203.0.113.7', $this->api->sent[0]['visitor']);
    }

    public function test_the_thank_you(): void
    {
        $response = $this->visit('/es/contacto', ['enviado' => '1']);
        $page = $this->page($response);

        $this->assertSame('Gracias', $this->text($page, '//main//h1'));
        $this->assertStringContainsString('Hemos recibido tu mensaje', $this->text($page, '//main'));
        $this->assertSame('noindex', $this->attribute($page, '//meta[@name="robots"]/@content'));
        $this->assertSame(0, $page->query('//form[@class="contact-form"]')->length);
        $this->assertSame([], $this->api->sent);
    }

    public function test_in_spanish_the_thank_you_is_in_spanish(): void
    {
        $response = $this->sendAsAPerson(self::WRITTEN, '/es/contacto');

        $this->assertSame('/es/contacto?enviado=1', $response->headers['Location']);
        $this->assertSame('es', $this->api->sent[0]['language']->value);
    }

    public function test_a_program_that_fills_in_the_hidden_field_is_thanked_and_nothing_is_sent(): void
    {
        $response = $this->sendAsAPerson(self::WRITTEN + ['website' => 'https://spam.example']);

        $this->assertSame([303, '/en/contact?sent=1'], [$response->status, $response->headers['Location']]);
        $this->assertSame([], $this->api->sent);
    }

    public function test_a_form_sent_within_seconds_of_being_shown_is_thanked_and_nothing_is_sent(): void
    {
        $response = $this->send('/en/contact', self::WRITTEN + ['shown' => $this->shown()]);

        $this->assertSame([303, '/en/contact?sent=1'], [$response->status, $response->headers['Location']]);
        $this->assertSame([], $this->api->sent);
    }

    public function test_a_time_the_site_did_not_sign_is_thanked_and_nothing_is_sent(): void
    {
        [$time] = explode('.', $this->shown());
        $this->time = '12:01';

        $this->send('/en/contact', self::WRITTEN + ['shown' => ($time - 600) . '.' . str_repeat('ab', 32)]);
        $this->send('/en/contact', self::WRITTEN);

        $this->assertSame([], $this->api->sent);
    }

    public function test_the_suggest_forms_signed_time_does_not_send_this_one(): void
    {
        $suggestShown = $this->attribute($this->page($this->visit('/en/suggest')), '//input[@name="shown"]/@value');
        $this->time = '12:01';

        $this->send('/en/contact', self::WRITTEN + ['shown' => $suggestShown]);

        $this->assertSame([], $this->api->sent);
    }

    public function test_a_form_left_open_a_day_is_shown_again_to_be_sent_afresh(): void
    {
        $shown = $this->shown();
        $this->day = self::inDays(2);

        $response = $this->send('/en/contact', self::WRITTEN + ['shown' => $shown]);
        $page = $this->page($response);

        $this->assertSame(200, $response->status);
        $this->assertSame('This form was open for a long time. Please check it and send it again.', $this->text($page, '//main//p[@role="alert"]'));
        $this->assertSame('Rosa Molina', $this->attribute($page, '//input[@name="name"]/@value'));
        $this->assertNotSame($shown, $this->attribute($page, '//input[@name="shown"]/@value'));
        $this->assertSame([], $this->api->sent);
    }

    public function test_what_the_api_refuses_is_said_beside_its_field_with_what_was_typed_kept(): void
    {
        $this->api->instead('/messages', new Refused(422, ['email' => ['The email field must be a valid email address.'], 'name' => ['The name field is required.']]));

        $response = $this->sendAsAPerson(['name' => '', 'email' => 'rosa at example', 'message' => 'Hello <b>there</b>']);
        $page = $this->page($response);

        $this->assertSame(200, $response->status);
        $this->assertSame("That isn't an email address.", $this->text($page, '//p[@id="c-email-refused"]'));
        $this->assertSame('Please give your name, in up to 100 letters.', $this->text($page, '//p[@id="c-name-refused"]'));
        $this->assertSame('true', $this->attribute($page, '//input[@name="email"]/@aria-invalid'));
        $this->assertSame('rosa at example', $this->attribute($page, '//input[@name="email"]/@value'));
        // What was typed is text, put back as text.
        $this->assertSame('Hello <b>there</b>', $this->text($page, '//textarea[@name="message"]'));
        $this->assertSame(0, $page->query('//textarea//b')->length);
        $this->assertSame(0, $page->query('//main//p[@role="alert"]')->length);
    }

    public function test_each_field_has_its_own_words_when_refused(): void
    {
        $this->api->instead('/messages', new Refused(422, ['message' => ['The message field is required.']]));

        $page = $this->page($this->sendAsAPerson(['message' => ''] + self::WRITTEN));

        $this->assertSame('Please write your message, in up to 5,000 letters.', $this->text($page, '//p[@id="c-message-refused"]'));
    }

    public function test_sending_too_often_is_said_over_the_form(): void
    {
        $this->api->instead('/messages', new Refused(429));

        $page = $this->page($this->sendAsAPerson(self::WRITTEN));

        $this->assertSame("You've sent several messages in a short time. Please wait a while and try again.", $this->text($page, '//main//p[@role="alert"]'));
        $this->assertSame('Rosa Molina', $this->attribute($page, '//input[@name="name"]/@value'));
    }

    public function test_an_api_that_fails_is_said_over_the_form_with_nothing_lost(): void
    {
        $this->api->instead('/messages', new ApiFailed('The API answered 500.'));

        $response = $this->sendAsAPerson(self::WRITTEN);
        $page = $this->page($response);

        $this->assertSame(200, $response->status);
        $this->assertSame("Your message couldn't be sent just now. Please try again in a few minutes: what you typed is still here.", $this->text($page, '//main//p[@role="alert"]'));
        // Its line breaks too: the helper's text() squeezes them.
        $this->assertSame(self::WRITTEN['message'], $page->query('//textarea[@name="message"]')->item(0)->textContent);
        $this->assertCount(1, $this->log->failures);
    }

    public function test_the_saved_api_takes_a_message_as_the_api_does(): void
    {
        $this->assertSame(['message' => 'Thank you. Your message has been sent.'], SavedApi::TAKEN_MESSAGE);
    }

    public function test_the_footer_and_the_about_page_lead_to_it_in_each_language(): void
    {
        $english = $this->page($this->visit('/en/about'));
        $spanish = $this->page($this->visit('/es/acerca'));

        $this->assertSame('/en/contact', $this->attribute($english, '//footer//a[normalize-space()="Contact"]/@href'));
        $this->assertSame('/es/contacto', $this->attribute($spanish, '//footer//a[normalize-space()="Contacto"]/@href'));
        $this->assertSame('/en/contact', $this->attribute($english, '//main//a[@class="contact"]/@href'));
        $this->assertSame('/es/contacto', $this->attribute($spanish, '//main//a[@class="contact"]/@href'));
    }
}
