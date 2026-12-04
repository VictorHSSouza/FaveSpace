<?php

namespace Tests\Unit;

use App\Services\DescriptionText;
use PHPUnit\Framework\TestCase;

class DescriptionTextTest extends TestCase
{
    public function test_removes_spoilers_markdown_links_and_tags_keeping_paragraphs(): void
    {
        $normalized = DescriptionText::normalize(
            "__Height:__ 173 cm<br>\r\nHe is *stubborn* and **loyal**.\n\n\n\nSee [Emilia](https://anilist.co/character/88572). ~!He dies often.!~ <i>Return by Death</i> &amp; more."
        );

        $this->assertSame(
            "Height: 173 cm\nHe is stubborn and loyal.\n\nSee Emilia.  Return by Death & more.",
            $normalized['text'],
        );
        $this->assertNull($normalized['source_credit']);
    }

    public function test_moves_the_final_credit_out_of_the_text(): void
    {
        $this->assertSame(
            ['text' => 'A samurai buys a dull sword.', 'source_credit' => 'IMDB'],
            DescriptionText::normalize("A samurai buys a dull sword.\n\n(Source: IMDB)"),
        );
        $this->assertSame(
            ['text' => 'Pirates.', 'source_credit' => 'MAL Rewrite'],
            DescriptionText::normalize('Pirates. [Written by MAL Rewrite]'),
        );
        $this->assertSame(
            ['text' => 'A credit (Source: here) in the middle stays.', 'source_credit' => null],
            DescriptionText::normalize('A credit (Source: here) in the middle stays.'),
        );
    }

    public function test_empty_or_spoiler_only_text_becomes_null(): void
    {
        $this->assertSame(['text' => null, 'source_credit' => null], DescriptionText::normalize(null));
        $this->assertSame(['text' => null, 'source_credit' => null], DescriptionText::normalize('  ~!Only a spoiler.!~ '));
    }
}
