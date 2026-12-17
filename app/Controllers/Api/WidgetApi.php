<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

class WidgetApi extends BaseController
{
    protected function setCorsHeaders()
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Session-Token');
        if ($this->request->getMethod() === 'OPTIONS') {
            header('HTTP/1.1 200 OK');
            exit();
        }
    }

    public function initSession()
    {
        $this->setCorsHeaders();

        $token    = trim($this->request->getPost('session_token') ?? '');
        $userName = trim($this->request->getPost('user_name') ?? 'ผู้เยี่ยมชม');
        $userTel  = trim($this->request->getPost('user_tel') ?? '');
        $userIp   = $this->request->getIPAddress();
        $ua       = $this->request->getUserAgent()->getAgentString();

        $now = date('Y-m-d H:i:s');

        if (!empty($token)) {
            $session = $this->db->table('tb_chat_sessions')->where('session_token', $token)->get()->getRow();
            if ($session) {
                // Resume session
                $this->db->table('tb_chat_sessions')->where('session_id', $session->session_id)->update([
                    'updated_at' => $now,
                    'user_ip'    => $userIp,
                    'user_agent' => $ua,
                ]);

                $messages = $this->db->table('tb_chat_messages')
                    ->where('session_id', $session->session_id)
                    ->orderBy('created_at', 'ASC')
                    ->get()
                    ->getResult();

                return $this->response->setJSON([
                    'status'   => 'success',
                    'session'  => $session,
                    'messages' => $messages,
                    'is_new'   => false
                ]);
            }
        }

        // Create new session
        $newToken = bin2hex(random_bytes(16));
        $this->db->table('tb_chat_sessions')->insert([
            'session_token'      => $newToken,
            'user_name'          => $userName,
            'user_tel'           => $userTel,
            'user_ip'            => $userIp,
            'user_agent'         => $ua,
            'status'             => 'active',
            'unread_user_count'  => 0,
            'unread_admin_count' => 0,
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);
        $sessionId = $this->db->insertID();

        // System greeting
        $greeting = [
            'session_id'      => $sessionId,
            'sender_type'     => 'system',
            'sender_name'     => 'ระบบ SKJ Live Chat',
            'message'         => "สวัสดีครับ/ค่ะ ยินดีต้อนรับสู่ระบบสนทนาสด โรงเรียนสวนกุหลาบวิทยาลัย (จิรประวัติ) นครสวรรค์\nสามารถพิมพ์สอบถามข้อมูล หรือฝากข้อความไว้ได้เลยครับ เจ้าหน้าที่และ AI Assistant พร้อมให้บริการครับ 🌸",
            'is_bot'          => 1,
            'is_read'         => 1,
            'created_at'      => $now
        ];
        $this->db->table('tb_chat_messages')->insert($greeting);

        $session = $this->db->table('tb_chat_sessions')->where('session_id', $sessionId)->get()->getRow();
        $messages = $this->db->table('tb_chat_messages')->where('session_id', $sessionId)->orderBy('created_at', 'ASC')->get()->getResult();

        // Alert Telegram on new session initiation
        $this->sendTelegramAlert($session, '✨ เริ่มต้นการติดต่อใหม่ผ่านวิดเจ็ตหน้าเว็บ', null);

        return $this->response->setJSON([
            'status'   => 'success',
            'session'  => $session,
            'messages' => $messages,
            'is_new'   => true
        ]);
    }

    public function pollMessages()
    {
        $this->setCorsHeaders();

        $token   = $this->request->getGet('token') ?? '';
        $afterId = (int)($this->request->getGet('after_id') ?? 0);

        if (empty($token)) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Token required']);
        }

        $session = $this->db->table('tb_chat_sessions')->where('session_token', $token)->get()->getRow();
        if (!$session) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Session not found']);
        }

        // Mark user unread to 0 and mark staff/bot messages as read
        if ($session->unread_user_count > 0) {
            $this->db->table('tb_chat_sessions')->where('session_id', $session->session_id)->update(['unread_user_count' => 0]);
        }
        $this->db->table('tb_chat_messages')
            ->where('session_id', $session->session_id)
            ->where('sender_type !=', 'user')
            ->where('is_read', 0)
            ->update(['is_read' => 1]);

        $query = $this->db->table('tb_chat_messages')
            ->where('session_id', $session->session_id);

        if ($afterId > 0) {
            $query->where('message_id >', $afterId);
        }

        $messages = $query->orderBy('created_at', 'ASC')->get()->getResult();

        return $this->response->setJSON([
            'status'         => 'success',
            'session'        => $session,
            'messages'       => $messages,
            'is_bot_paused'  => (int)$session->is_bot_paused,
            'session_status' => $session->status,
        ]);
    }

    public function sendMessage()
    {
        $this->setCorsHeaders();

        $token          = $this->request->getPost('token') ?? '';
        $message        = trim($this->request->getPost('message') ?? '');
        $attachmentUrl  = $this->request->getPost('attachment_url') ?? null;
        $attachmentType = $this->request->getPost('attachment_type') ?? null;

        if (empty($token)) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Token required']);
        }

        $session = $this->db->table('tb_chat_sessions')->where('session_token', $token)->get()->getRow();
        if (!$session) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Session not found']);
        }

        $now = date('Y-m-d H:i:s');

        // Insert user message
        $this->db->table('tb_chat_messages')->insert([
            'session_id'      => $session->session_id,
            'sender_type'     => 'user',
            'sender_name'     => $session->user_name,
            'message'         => $message,
            'attachment_url'  => $attachmentUrl,
            'attachment_type' => $attachmentType,
            'is_bot'          => 0,
            'is_read'         => 0,
            'created_at'      => $now
        ]);
        $msgId = $this->db->insertID();

        // Update session
        $this->db->table('tb_chat_sessions')->where('session_id', $session->session_id)
            ->set('updated_at', $now)
            ->set('unread_admin_count', 'COALESCE(unread_admin_count, 0) + 1', false)
            ->update();

        \App\Libraries\StaffPushNotifier::notifyIncomingMessage($this->db, $session, $message);

        // Send Telegram alert
        $this->sendTelegramAlert($session, $message, $attachmentUrl);

        // Check if AI Bot should answer
        $botReply = null;
        if (!$session->is_bot_paused) {
            $botReply = $this->tryAiReply($session, $message);
        }

        $newMsg = $this->db->table('tb_chat_messages')->where('message_id', $msgId)->get()->getRow();

        return $this->response->setJSON([
            'status'    => 'success',
            'message'   => $newMsg,
            'bot_reply' => is_array($botReply) ? ($botReply['message'] ?? null) : $botReply,
            'bot_msg'   => $botReply
        ]);
    }

    public function uploadAttachment()
    {
        $this->setCorsHeaders();

        $file = $this->request->getFile('file');
        if (!$file || !$file->isValid()) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'ไฟล์ไม่ถูกต้อง']);
        }

        $allowedMimes = [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
            'gif' => ['image/gif'], 'webp' => ['image/webp'], 'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'xls' => ['application/vnd.ms-excel', 'application/cdfv2'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'zip' => ['application/zip', 'application/x-zip', 'application/x-zip-compressed'],
        ];
        $ext = strtolower($file->getClientExtension());
        $mime = strtolower($file->getMimeType() ?? '');
        if (!isset($allowedMimes[$ext]) || !in_array($mime, $allowedMimes[$ext], true)) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'นามสกุลไฟล์ไม่ถูกต้อง']);
        }

        $uploadPath = FCPATH . 'uploads/chat/';
        if (!is_dir($uploadPath)) mkdir($uploadPath, 0777, true);

        $newName = $file->getRandomName();
        $file->move($uploadPath, $newName);

        $fullUrl = base_url('uploads/chat/' . $newName);
        $type = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']) ? 'image' : 'file';

        return $this->response->setJSON([
            'status'          => 'success',
            'attachment_url'  => $fullUrl,
            'attachment_type' => $type,
            'file_name'       => $file->getClientName()
        ]);
    }

    protected function sendTelegramAlert($session, $message, $attachmentUrl)
    {
        try {
            $tg = $this->db->table('tb_telegram_config')->where('telegram_id', 1)->get()->getRow();
            if (!$tg || $tg->telegram_status !== 'on' || empty($tg->telegram_bot_token) || empty($tg->telegram_chat_id)) {
                return;
            }

            $deskUrl = base_url('chat/desk?session=' . $session->session_id);
            $msgPreview = $message ?: ($attachmentUrl ? '[แนบไฟล์/รูปภาพ]' : 'เริ่มต้นการสนทนาใหม่');

            $text = "🔔 *มีข้อความใหม่จากผู้ใช้ (SKJ Live Chat)*\n\n"
                  . "👤 *ชื่อผู้ติดต่อ:* " . ($session->user_name ?: 'ผู้ใช้งานทั่วไป') . "\n"
                  . "📞 *เบอร์โทร:* " . ($session->user_tel ?: 'ไม่ได้ระบุ') . "\n"
                  . "💬 *ข้อความ:* " . mb_substr($msgPreview, 0, 300) . "\n"
                  . "⏰ *เวลา:* " . date('d/m/Y H:i:s') . "\n\n"
                  . "👉 [คลิกเพื่อเปิดหน้าจอ Live Chat Desk ตอบกลับ]({$deskUrl})";

            $inlineKeyboard = [
                'inline_keyboard' => [
                    [
                        [
                            'text' => '💬 เปิดตอบกลับใน Live Chat Desk',
                            'url'  => $deskUrl
                        ]
                    ]
                ]
            ];

            $client = \Config\Services::curlrequest();
            $client->post("https://api.telegram.org/bot{$tg->telegram_bot_token}/sendMessage", [
                'form_params' => [
                    'chat_id'      => $tg->telegram_chat_id,
                    'text'         => $text,
                    'parse_mode'   => 'Markdown',
                    'reply_markup' => json_encode($inlineKeyboard)
                ],
                'http_errors' => false,
                'timeout'     => 5
            ]);
        } catch (\Exception $e) {
            // Ignore error so client chat flow doesn't fail
        }
    }

    protected function tryAiReply($session, $userMsg)
    {
        $reply = $this->generateAiReplyForSession($session, $userMsg);
        return $reply ? (array) $reply : null;
    }
}
