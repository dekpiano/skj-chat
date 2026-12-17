<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;
use App\Models\AgentModel;

abstract class BaseController extends Controller
{
    protected $request;
    protected $helpers = ['url', 'form', 'text', 'cookie'];
    protected $session;
    protected $db;
    protected $currentAgent = null;
    protected $data = [];

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->session = \Config\Services::session();
        $this->db = \Config\Database::connect();

        $this->loadCurrentAgent();

        $this->data = [
            'appName'      => 'SKJ Live Chat Console',
            'schoolName'   => 'โรงเรียนสวนกุหลาบวิทยาลัย (จิรประวัติ) นครสวรรค์',
            'currentAgent' => $this->currentAgent,
            'activeMenu'   => '',
        ];
    }

    protected function loadCurrentAgent()
    {
        $agentModel = new AgentModel();
        $agentId = $this->session->get('chat_agent_id');

        if ($agentId) {
            $this->currentAgent = $agentModel->find($agentId);
        }

        // Auto-restore session from persistent remember cookie if session is expired/missing
        if (!$this->currentAgent) {
            $rememberToken = $this->request->getCookie('skj_agent_remember');
            if ($rememberToken) {
                $hashedToken = hash('sha256', $rememberToken);
                $agent = $agentModel->where('remember_token', $hashedToken)
                                   ->where('status', 'active')
                                   ->first();

                if ($agent) {
                    $this->currentAgent = $agent;
                    // Restore session data
                    $this->session->set([
                        'chat_agent_id'     => $agent->agent_id,
                        'chat_agent_email'  => $agent->email,
                        'chat_agent_name'   => $agent->fullname,
                        'chat_agent_role'   => $agent->role,
                        'chat_agent_avatar' => $agent->avatar,
                        'chat_logged_in'    => true
                    ]);
                } else {
                    // Invalid/revoked token, clear cookie
                    delete_cookie('skj_agent_remember');
                }
            }
        }

        if ($this->currentAgent) {
            // update last_active_at periodically
            $agentModel->update($this->currentAgent->agent_id, [
                'last_active_at' => date('Y-m-d H:i:s'),
                'online_status'  => $this->currentAgent->online_status === 'offline' ? 'online' : $this->currentAgent->online_status
            ]);
        }
    }

    protected function checkAuth()
    {
        if (!$this->currentAgent) {
            $redirectUrl = current_url(true)->__toString();
            $this->session->set('redirect_after_login', $redirectUrl);
            return redirect()->to(base_url('auth/login'));
        }
        return null;
    }

    protected function requireRole(array $allowedRoles)
    {
        if ($redir = $this->checkAuth()) {
            return $redir;
        }

        if (!in_array($this->currentAgent->role, $allowedRoles)) {
            return redirect()->to(base_url('chat/desk'))->with('error', 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }

        return null;
    }

    public function generateAiReplyForSession($session, $userMsg = null, bool $manual = false)
    {
        if (is_numeric($session)) {
            $session = $this->db->table('tb_chat_sessions')->where('session_id', $session)->get()->getRow();
        }
        if (!$session) return null;

        $aiConfig = $this->db->table('tb_chat_ai_config')->where('ai_id', 1)->get()->getRow();
        if (!$aiConfig || $aiConfig->ai_status !== 'on') {
            return null;
        }

        // If no userMsg provided, get the last message in this session
        if (empty($userMsg)) {
            $lastUserMsg = $this->db->table('tb_chat_messages')
                ->where('session_id', $session->session_id)
                ->where('sender_type', 'user')
                ->orderBy('message_id', 'DESC')
                ->get()
                ->getRow();
            $userMsg = $lastUserMsg->message ?? '';
        }

        if (empty($userMsg)) return null;

        // Load Knowledge Base
        $knowledgeItems = $this->db->table('tb_chat_ai_knowledge')->where('status', 'on')->get()->getResult();
        $knowledgeText = (new \App\Libraries\KnowledgeSelector())->select($knowledgeItems, $userMsg);

        $formatGuide = "\n\nกฎการเรียบเรียงและตอบคำถาม (สำคัญมาก):\n"
                     . "- เรียบเรียงประโยคและข้อความให้อ่านง่าย ลื่นไหล สละสลวย เหมือนอ่านบทความหรือหนังสือ\n"
                     . "- ไม่เว้นบรรทัดพร่ำเพรื่อ ไม่เคาะบรรทัดว่างซ้ำซ้อนหลายบรรทัด ให้ข้อความร้อยเรียงกระชับและต่อเนื่องเป็นธรรมชาติ\n"
                     . "- หากมีรายการข้อมูล ให้ใช้เครื่องหมายจุดนำหัวข้อ (•) เรียงต่อกันอย่างกระชับ ไม่ต้องเว้นบรรทัดว่างคั่นระหว่างข้อ\n"
                     . "- หากมีลิงก์ ให้แสดงในรูปแบบ '[ชื่อลิงก์](URL)' หรือแทรกในประโยคอย่างแนบเนียน\n"
                     . "- หากมีเบอร์โทรศัพท์ ให้ระบุเป็นลิงก์โทร เช่น '[056-009-667](tel:056009667)' เพื่อให้ผู้ใช้แตะโทรออกได้ทันที\n"
                     . "- ตอบด้วยความเป็นมิตร อบอุ่น สุภาพ ไพเราะ ใช้คำลงท้าย ค่ะ/นะคะ ในนาม 'น้องกุหลาบ (SKJ AI Assistant)' 🌸\n"
                     . "- หากคำถามเป็นเรื่องส่วนบุคคลที่ไม่มีในระบบ หรือต้องการติดต่อเจ้าหน้าที่ ให้แนะนำโทร 056-009-667 หรือพิมพ์ฝากชื่อ-เบอร์โทรไว้ในแชทเพื่อให้คุณครูติดต่อกลับนะคะ";

        $systemInstruction = ($aiConfig->ai_system_prompt ?? '') . $formatGuide . "\n\n"
                           . "คลังข้อมูลอ้างอิงของโรงเรียน (Knowledge Base):\n" . $knowledgeText;

        // Fetch last 6 messages for context
        $history = $this->db->table('tb_chat_messages')
            ->where('session_id', $session->session_id)
            ->orderBy('created_at', 'DESC')
            ->limit(6)
            ->get()
            ->getResult();
        $history = array_reverse($history);

        $rawContents = [];
        foreach ($history as $h) {
            $msgText = trim($h->message ?? '');
            if ($msgText === '') continue;
            $rawContents[] = [
                'role'  => ($h->sender_type === 'user') ? 'user' : 'model',
                'parts' => [['text' => $msgText]]
            ];
        }

        // Normalize consecutive turns with the same role for Gemini API compliance
        $contents = [];
        foreach ($rawContents as $item) {
            $lastIdx = count($contents) - 1;
            if ($lastIdx >= 0 && $contents[$lastIdx]['role'] === $item['role']) {
                $contents[$lastIdx]['parts'][] = $item['parts'][0];
            } else {
                $contents[] = $item;
            }
        }

        if (empty($contents)) {
            $contents[] = [
                'role'  => 'user',
                'parts' => [['text' => $userMsg]]
            ];
        }

        $reply = (new \App\Libraries\AiProvider())->generate($aiConfig, $systemInstruction, $contents);
        if (!$reply) return null;

        // A staff member may have taken over while the provider was responding.
        $latest = $this->db->table('tb_chat_sessions')->where('session_id', $session->session_id)->get()->getRow();
        if (!$latest || (!$manual && (int) $latest->is_bot_paused === 1)) return null;

        $now = date('Y-m-d H:i:s');
        $this->db->table('tb_chat_messages')->insert([
            'session_id' => $session->session_id,
            'sender_type' => 'system',
            'sender_name' => 'น้องกุหลาบ (SKJ AI Assistant)',
            'message' => $reply['text'],
            'is_bot' => 1,
            'is_read' => 0,
            'created_at' => $now,
        ]);
        $botMsgId = $this->db->insertID();
        $this->db->table('tb_chat_sessions')->where('session_id', $session->session_id)
            ->set('unread_user_count', 'unread_user_count + 1', false)
            ->set('updated_at', $now)->update();
        return $this->db->table('tb_chat_messages')->where('message_id', $botMsgId)->get()->getRow();

    }
}
