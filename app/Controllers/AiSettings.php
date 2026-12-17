<?php

namespace App\Controllers;

use App\Models\AiConfigModel;

class AiSettings extends BaseController
{
    public function index()
    {
        if ($redir = $this->requireRole(['superadmin', 'admin'])) return $redir;

        $aiModel = new AiConfigModel();
        $aiConfig = $aiModel->find(1);

        $data = [
            'title'      => 'ตั้งค่า AI Assistant',
            'activeMenu' => 'ai_settings',
            'aiConfig'   => $aiConfig,
        ];

        return view('settings/ai', array_merge($this->data, $data));
    }

    public function save()
    {
        if ($redir = $this->requireRole(['superadmin', 'admin'])) return $redir;

        $apiKey       = trim($this->request->getPost('ai_api_key') ?? '');
        $model        = trim($this->request->getPost('ai_model') ?? 'gemini-3.8-flash');
        $systemPrompt = trim($this->request->getPost('ai_system_prompt') ?? '');
        $status       = $this->request->getPost('ai_status') === 'on' ? 'on' : 'off';
        $temperature  = (float)$this->request->getPost('ai_temperature');
        $maxTokens    = (int)$this->request->getPost('ai_max_tokens');
        $provider     = $this->request->getPost('ai_provider');
        $openaiKey    = trim($this->request->getPost('openai_api_key') ?? '');
        $openaiModel  = trim($this->request->getPost('openai_model') ?? 'gpt-4o-mini');
        $groqKey      = trim($this->request->getPost('groq_api_key') ?? '');
        $groqModel    = trim($this->request->getPost('groq_model') ?? 'openai/gpt-oss-20b');
        $fallback     = $this->request->getPost('ai_fallback_provider');
        $fallbackOn   = $this->request->getPost('ai_fallback_enabled') === 'on';
        if (!in_array($provider, ['gemini', 'openai', 'groq'], true) || !in_array($fallback, ['gemini', 'openai', 'groq'], true) || ($fallbackOn && $fallback === $provider) || !preg_match('/^[a-zA-Z0-9._-]{1,100}$/', $openaiModel) || !preg_match('/^[a-zA-Z0-9._\/-]{1,100}$/', $groqModel)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'ผู้ให้บริการหรือชื่อโมเดลไม่ถูกต้อง']);
        }

        $aiModel = new AiConfigModel();
        $settings = [
            'ai_provider'      => $provider,
            'openai_model'     => $openaiModel,
            'groq_model'       => $groqModel,
            'ai_fallback_provider' => $fallback,
            'ai_fallback_enabled' => $fallbackOn ? 1 : 0,
            'ai_model'         => $model,
            'ai_system_prompt' => $systemPrompt,
            'ai_status'        => $status,
            'ai_temperature'   => max(0, min(1, $temperature)),
            'ai_max_tokens'    => max(100, min(8192, $maxTokens ?: 500)),
            'updated_at'       => date('Y-m-d H:i:s'),
        ];
        if ($apiKey !== '') $settings['ai_api_key'] = $apiKey;
        if ($openaiKey !== '') $settings['openai_api_key'] = $openaiKey;
        if ($groqKey !== '') $settings['groq_api_key'] = $groqKey;
        if (!$aiModel->update(1, $settings)) {
            return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => 'ไม่สามารถบันทึกการตั้งค่าได้']);
        }

        return $this->response->setJSON([
            'status'  => 'success',
            'message' => 'บันทึกการตั้งค่า AI สำเร็จ'
        ]);
    }

    public function testAi()
    {
        if ($redir = $this->requireRole(['superadmin', 'admin'])) return $redir;
        $prompt = trim($this->request->getPost('prompt') ?? '');
        $provider = $this->request->getPost('provider') ?? 'configured';
        if (!in_array($provider, ['configured', 'gemini', 'openai', 'groq'], true)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'ผู้ให้บริการที่เลือกไม่ถูกต้อง']);
        }
        $config = (new AiConfigModel())->find(1);
        if (!$config || $prompt === '') {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'กรุณาระบุคำถามและตั้งค่า AI']);
        }
        if ($provider !== 'configured') {
            $keyField = ['gemini' => 'ai_api_key', 'openai' => 'openai_api_key', 'groq' => 'groq_api_key'][$provider];
            if (empty($config->{$keyField})) {
                return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'ยังไม่ได้บันทึก API key ของผู้ให้บริการที่เลือก']);
            }
            $config->ai_provider = $provider;
            $config->ai_fallback_enabled = 0;
        }
        $ai = new \App\Libraries\AiProvider();
        $result = $ai->generate($config, $config->ai_system_prompt ?? '', [
            ['role' => 'user', 'parts' => [['text' => $prompt]]],
        ]);
        if (!$result) return $this->response->setJSON(['status' => 'error', 'message' => $ai->getLastFailure() ?? 'ไม่สามารถเชื่อมต่อผู้ให้บริการที่ตั้งค่าไว้ได้']);
        return $this->response->setJSON(['status' => 'success', 'reply' => $result['text'], 'provider' => $result['provider']]);
    }
}
