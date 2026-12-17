<?php

use PHPUnit\Framework\TestCase;
use App\Libraries\AiProvider;

require_once __DIR__ . '/../app/Libraries/AiProvider.php';

final class AiProviderTest extends TestCase
{
    private function config(string $provider, bool $fallback): object
    {
        return (object) ['ai_provider' => $provider, 'ai_fallback_enabled' => (int) $fallback,
            'ai_api_key' => 'gemini-key', 'openai_api_key' => 'openai-key',
            'ai_model' => 'gemini-test', 'openai_model' => 'openai-test',
            'ai_temperature' => 0.4, 'ai_max_tokens' => 500];
    }

    public function testFallsBackToOpenAiAndPreservesContext(): void
    {
        $calls = [];
        $provider = new AiProvider(function ($url, $options) use (&$calls) {
            $calls[] = [$url, $options];
            $status = count($calls) === 1 ? 503 : 200;
            return new class($status) {
                public function __construct(private int $status) {}
                public function getStatusCode() { return $this->status; }
                public function getBody() { return '{"choices":[{"message":{"content":"คำตอบ"}}]}'; }
            };
        });
        $result = $provider->generate($this->config('gemini', true), 'system', [['role' => 'user', 'parts' => [['text' => 'question']]]]);
        self::assertSame(['text' => 'คำตอบ', 'provider' => 'openai'], $result);
        self::assertCount(2, $calls);
        self::assertSame('question', $calls[1][1]['json']['messages'][1]['content']);
        self::assertStringNotContainsString('gemini-key', $calls[0][0]);
    }

    public function testDisabledFallbackDoesNotCallSecondProvider(): void
    {
        $calls = 0;
        $provider = new AiProvider(function () use (&$calls) {
            ++$calls;
            return new class { public function getStatusCode() { return 500; } };
        });
        self::assertNull($provider->generate($this->config('openai', false), '', []));
        self::assertSame(1, $calls);
    }

    public function testFallsBackFromOpenAiToGemini(): void
    {
        $calls = 0;
        $provider = new AiProvider(function () use (&$calls) {
            ++$calls;
            return new class($calls) {
                public function __construct(private int $calls) {}
                public function getStatusCode() { return $this->calls === 1 ? 429 : 200; }
                public function getBody() { return '{"candidates":[{"content":{"parts":[{"text":"fallback"}]}}]}'; }
            };
        });
        self::assertSame('gemini', $provider->generate($this->config('openai', true), '', [])['provider']);
        self::assertSame(2, $calls);
    }

    public function testGroqIsUsedAsConfiguredFallback(): void
    {
        $calls = [];
        $provider = new AiProvider(function ($url, $options) use (&$calls) {
            $calls[] = [$url, $options];
            return new class(count($calls)) {
                public function __construct(private int $n) {}
                public function getStatusCode() { return $this->n === 1 ? 503 : 200; }
                public function getBody() { return '{"choices":[{"message":{"content":"ตอบจาก Groq"}}]}'; }
            };
        });
        $config = $this->config('gemini', true);
        $config->ai_fallback_provider = 'groq';
        $config->groq_api_key = 'groq-key';
        $config->groq_model = 'openai/gpt-oss-20b';
        $result = $provider->generate($config, 'system', [['role' => 'user', 'parts' => [['text' => 'hello']]]]);
        self::assertSame('groq', $result['provider']);
        self::assertSame('https://api.groq.com/openai/v1/chat/completions', $calls[1][0]);
        self::assertSame('openai/gpt-oss-20b', $calls[1][1]['json']['model']);
        self::assertSame('Bearer groq-key', $calls[1][1]['headers']['Authorization']);
    }

    public function testGroqPrimaryFallsBackToGeminiOnRateLimit(): void
    {
        $calls = [];
        $provider = new AiProvider(function ($url) use (&$calls) {
            $calls[] = $url;
            return new class(count($calls)) {
                public function __construct(private int $n) {}
                public function getStatusCode() { return $this->n === 1 ? 429 : 200; }
                public function getBody() { return '{"candidates":[{"content":{"parts":[{"text":"gemini reply"}]}}]}'; }
            };
        });
        $config = $this->config('groq', true);
        $config->groq_api_key = 'groq-key';
        $config->groq_model = 'openai/gpt-oss-20b';
        $config->ai_fallback_provider = 'gemini';
        self::assertSame('gemini', $provider->generate($config, '', [])['provider']);
        self::assertCount(2, $calls);
    }

    public function testRateLimitReportsUsefulErrorWithoutLeakingProviderResponse(): void
    {
        $provider = new AiProvider(function () {
            return new class {
                public function getStatusCode() { return 429; }
                public function getBody() { return 'secret provider response'; }
            };
        });
        self::assertNull($provider->generate($this->config('gemini', false), '', []));
        self::assertStringContainsString('429', $provider->getLastFailure());
        self::assertStringNotContainsString('secret', $provider->getLastFailure());
    }
}
