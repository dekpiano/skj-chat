<?php

use App\Libraries\KnowledgeSelector;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/Libraries/KnowledgeSelector.php';

final class KnowledgeSelectorTest extends TestCase
{
    public function testFindsRelevantThaiContentBeyondFirstTwoThousandCharacters(): void
    {
        $items = [(object) ['title' => 'ข้อมูล', 'content' => str_repeat('ทดสอบ', 500) . 'กำหนดการรับสมัครนักเรียนมกราคม']];
        $selected = (new KnowledgeSelector())->select($items, 'กำหนดการรับสมัครนักเรียน');
        self::assertStringContainsString('กำหนดการรับสมัครนักเรียน', $selected);
        self::assertLessThanOrEqual(3000, mb_strlen($selected));
    }

    public function testEmptyQueryDoesNotSendEntireKnowledgeBase(): void
    {
        self::assertSame('', (new KnowledgeSelector())->select([(object) ['title' => 'ข้อมูล', 'content' => 'เนื้อหา']], ''));
    }
}
