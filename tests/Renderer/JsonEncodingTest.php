<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Test\Renderer;

use Jfcherng\Diff\DiffHelper;
use PHPUnit\Framework\TestCase;

/**
 * Test JSON renderers with malformed UTF-8.
 *
 * @covers \Jfcherng\Diff\Renderer\AbstractRenderer
 * @covers \Jfcherng\Diff\Renderer\Text\JsonText
 *
 * @internal
 */
final class JsonEncodingTest extends TestCase
{
    public function testInvalidUtf8IsSubstituted(): void
    {
        $result = DiffHelper::calculate('foo', "b\xffr", 'JsonText');

        self::assertSame("b\u{fffd}r", json_decode($result, true)[0][0]['new']['lines'][0]);
    }

    public function testInvalidUtf8FlagOfUserIsRespected(): void
    {
        $result = DiffHelper::calculate('foo', "b\xffr", 'JsonText', [], [
            'jsonEncodeFlags' => \JSON_INVALID_UTF8_IGNORE,
        ]);

        self::assertSame('br', json_decode($result, true)[0][0]['new']['lines'][0]);
    }

    public function testThrowFlagOfUserIsRespected(): void
    {
        $this->expectException(\JsonException::class);

        DiffHelper::calculate('foo', "b\xffr", 'JsonText', [], ['jsonEncodeFlags' => \JSON_THROW_ON_ERROR]);
    }
}
