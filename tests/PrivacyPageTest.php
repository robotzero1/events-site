<?php

declare(strict_types=1);

namespace EventsSite\Tests;

use EventsSite\Tests\Support\Browsing;
use PHPUnit\Framework\TestCase;

/**
 * What the site does with what people send it and what their visits leave behind, in each language, and the ways
 * to it: the footer, and a line under each form.
 */
final class PrivacyPageTest extends TestCase
{
    use Browsing;

    protected function setUp(): void
    {
        $this->setUpBrowsing();
    }

    public function test_the_page_in_english(): void
    {
        $response = $this->visit('/en/privacy');
        $page = $this->page($response);

        $this->assertSame(200, $response->status);
        $this->assertSame('Privacy', $this->text($page, '//main//h1'));
        $this->assertSame('/es/privacidad', $this->attribute($page, '//a[@hreflang="es"]/@href'));
        $this->assertSame(
            ['Who is responsible', 'What we keep, and for how long', 'Cookies', 'Who else sees it', 'Your rights'],
            $this->texts($page, '//main//h2'),
        );

        $main = $this->text($page, '//main');
        // What is true of the site, said plainly: checked against the code and the server on 2026-12-16.
        $this->assertStringContainsString('This site sets no cookies', $main);
        $this->assertStringContainsString('14 days', $main);
        // The visit statistics, counted from the site's own log, in which nginx shortens every address.
        $this->assertStringContainsString('simple visit statistics', $main);
        $this->assertStringContainsString('no whole IP address', $main);
        $this->assertStringContainsString('until we delete it', $main);
        $this->assertStringContainsString('90 days', $main);
        $this->assertStringContainsString('European Union', $main);
        $this->assertStringContainsString('aepd.es', $main);
    }

    public function test_the_page_in_spanish(): void
    {
        $page = $this->page($this->visit('/es/privacidad'));

        $this->assertSame('Privacidad', $this->text($page, '//main//h1'));
        $this->assertSame('/en/privacy', $this->attribute($page, '//a[@hreflang="en"]/@href'));
        $this->assertStringContainsString('Esta web no usa cookies', $this->text($page, '//main'));
    }

    public function test_it_names_who_is_responsible_and_no_placeholder(): void
    {
        foreach (['/en/privacy', '/es/privacidad'] as $path) {
            $main = $this->text($this->page($this->visit($path)), '//main');

            $this->assertStringContainsString('Andrew McCabe', $main, $path);
            $this->assertStringNotContainsString('[', $main, $path);
        }
    }

    public function test_it_leads_to_the_contact_page_to_ask_for_anything_and_to_the_aepd(): void
    {
        $page = $this->page($this->visit('/en/privacy'));

        $this->assertSame('/en/contact', $this->attribute($page, '//main//a[@class="contact"]/@href'));
        $this->assertSame('https://www.aepd.es/', $this->attribute($page, '//main//a[@class="aepd"]/@href'));
    }

    public function test_the_footer_leads_to_it_in_each_language(): void
    {
        $this->assertSame('/en/privacy', $this->attribute($this->page($this->visit('/en/about')), '//footer//a[normalize-space()="Privacy"]/@href'));
        $this->assertSame('/es/privacidad', $this->attribute($this->page($this->visit('/es/acerca')), '//footer//a[normalize-space()="Privacidad"]/@href'));
    }

    public function test_each_form_says_where_what_is_sent_goes(): void
    {
        foreach (['/en/contact', '/en/suggest'] as $path) {
            $page = $this->page($this->visit($path));

            $this->assertSame('/en/privacy', $this->attribute($page, '//main//p[@class="privacy-note"]/a/@href'), $path);
        }

        $this->assertSame('/es/privacidad', $this->attribute($this->page($this->visit('/es/contacto')), '//main//p[@class="privacy-note"]/a/@href'));
    }
}
