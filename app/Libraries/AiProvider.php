<?php

namespace App\Libraries;

/** Shared provider selection for the chatbot and settings playground. */
class AiProvider
{
    private $transport;
    private ?string $lastFailure = null;

    public function getLastFailure(): ?string
    {
        return $this->lastFailure;
    }

    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport ?? static function (string $url, array $options) {
            return \Config\Services::curlrequest()->post($url, $options);
        };
    }

    public function generate(object $config, string $system, array $contents): ?array
    {
        $this->lastFailure = null;
        $primary = in_array($config->ai_provider ?? '', ['gemini', 'openai', 'groq'], true) ? $config->ai_provider : 'gemini';
        $providers = [$primary];
        if ((int) ($config->ai_fallback_enabled ?? 0) === 1) {
            $fallback = $config->ai_fallback_provider ?? ($primary === 'gemini' ? 'openai' : 'gemini');
            if (in_array($fallback, ['gemini', 'openai', 'groq'], true) && $fallback !== $primary) $providers[] = $fallback;
        }

        foreach ($providers as $provider) {
            $key = trim((string) ($provider === 'gemini' ? ($config->ai_api_key ?? '') : ($provider === 'groq' ? ($config->groq_api_key ?? '') : ($config->openai_api_key ?? ''))));
            if ($key === '') {
                $this->lastFailure = 'ยังไม่ได้ตั้งค่า API key ของผู้ให้บริการ';
                continue;
            }
            $options = ['http_errors' => false, 'timeout' => 12, 'connect_timeout' => 5];
            if ($provider !== 'gemini') {
                $messages = [['role' => 'system', 'content' => $system]];
                foreach ($contents as $turn) {
                    $text = implode("\n", array_column($turn['parts'], 'text'));
                    if ($text !== '') $messages[] = ['role' => $turn['role'] === 'user' ? 'user' : 'assistant', 'content' => $text];
                }
                $url = $provider === 'groq' ? 'https://api.groq.com/openai/v1/chat/completions' : 'https://api.openai.com/v1/chat/completions';
                $options['headers'] = ['Authorization' => 'Bearer ' . $key];
                $options['json'] = [
                    'model' => $provider === 'groq' ? ($config->groq_model ?: 'openai/gpt-oss-20b') : ($config->openai_model ?: 'gpt-4o-mini'),
                    'messages' => $messages,
                    'max_completion_tokens' => (int) ($config->ai_max_tokens ?: 500),
                ];
            } else {
                $model = $config->ai_model ?: 'gemini-flash-latest';
                $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
                $options['headers'] = ['x-goog-api-key' => $key];
                $options['json'] = [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => $contents,
                    'generationConfig' => ['temperature' => (float) ($config->ai_temperature ?? 0.7), 'maxOutputTokens' => (int) ($config->ai_max_tokens ?: 500)],
                ];
            }
            try {
                $response = ($this->transport)($url, $options);
                $statusCode = $response->getStatusCode();
                if ($statusCode < 200 || $statusCode >= 300) {
                    $this->lastFailure = match ($statusCode) {
                        429 => 'ผู้ให้บริการจำกัดการใช้งาน (HTTP 429) โปรดตรวจสอบโควตา อัตราการเรียกใช้งาน หรือเครดิต แล้วลองใหม่',
                        401, 403 => 'ผู้ให้บริการปฏิเสธการเข้าถึง (HTTP ' . $statusCode . ') โปรดตรวจสอบ API key และสิทธิ์',
                        404 => 'ไม่พบโมเดลที่ตั้งค่าไว้ (HTTP 404) โปรดตรวจสอบชื่อโมเดลและสิทธิ์',
                        413 => 'ข้อมูลที่ส่งให้ผู้ให้บริการมากเกินขีดจำกัด (HTTP 413) โปรดลดความยาวคำสั่งหรือข้อความ',
                        default => 'ผู้ให้บริการตอบกลับผิดพลาด (HTTP ' . $statusCode . ') โปรดลองใหม่',
                    };
                    continue;
                }
                $data = json_decode($response->getBody(), true);
                $text = $provider !== 'gemini' ? ($data['choices'][0]['message']['content'] ?? '') : ($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
                if (is_string($text) && trim($text) !== '') return ['text' => trim($text), 'provider' => $provider];
                $this->lastFailure = 'ผู้ให้บริการไม่ได้ส่งข้อความตอบกลับ โปรดลองใหม่หรือตรวจสอบการตั้งค่าโมเดล';
            } catch (\Throwable $e) {
                $this->lastFailure = preg_match('/(?:timed out|timeout)/i', $e->getMessage())
                    ? 'หมดเวลารอคำตอบจากผู้ให้บริการ โปรดลองใหม่หรือตรวจสอบสถานะบริการ'
                    : 'เชื่อมต่อผู้ให้บริการไม่สำเร็จ โปรดตรวจสอบเครือข่ายและลองใหม่';
                log_message('error', 'AI provider request failed: ' . $provider);
            }
        }
        return null;
    }
}
