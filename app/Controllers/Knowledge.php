<?php

namespace App\Controllers;

use App\Models\KnowledgeModel;

class Knowledge extends BaseController
{
    public function index()
    {
        if ($redir = $this->checkAuth()) return $redir;

        $knowledgeModel = new KnowledgeModel();
        $items = $knowledgeModel->orderBy('created_at', 'DESC')->findAll();

        $stats = [
            'total'    => count($items),
            'active'   => count(array_filter($items, fn($i) => $i->status === 'on')),
            'urlCount' => count(array_filter($items, fn($i) => $i->source_type === 'url')),
            'docCount' => count(array_filter($items, fn($i) => in_array($i->source_type, ['file', 'pdf', 'doc']))),
        ];

        $data = [
            'title'      => 'จัดการคลังความรู้ AI (Knowledge Base)',
            'activeMenu' => 'knowledge',
            'items'      => $items,
            'stats'      => $stats
        ];

        return view('knowledge/index', array_merge($this->data, $data));
    }

    public function saveUrl()
    {
        if ($redir = $this->checkAuth()) return $redir;

        $url = trim($this->request->getPost('url') ?? '');
        $title = trim($this->request->getPost('title') ?? '');

        if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'URL ไม่ถูกต้อง']);
        }

        // Fetch URL content
        try {
            $client = \Config\Services::curlrequest();
            $res = $client->get($url, [
                'headers' => ['User-Agent' => 'SKJ-Chatbot-Crawler/1.0'],
                'timeout' => 15,
                'http_errors' => false
            ]);

            $html = $res->getBody();
            // Clean text
            $text = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html);
            $text = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $text);
            $text = strip_tags($text);
            $text = preg_replace('/\s+/', ' ', $text);
            $text = trim($text);

            if (empty($title)) {
                if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $matches)) {
                    $title = trim($matches[1]);
                } else {
                    $title = parse_url($url, PHP_URL_HOST);
                }
            }

            $knowledgeModel = new KnowledgeModel();
            $knowledgeModel->insert([
                'title'       => $title ?: $url,
                'source_type' => 'url',
                'source_url'  => $url,
                'content'     => mb_substr($text, 0, 15000),
                'char_count'  => mb_strlen($text),
                'status'      => 'on',
            ]);

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'เพิ่มข้อมูลจากเว็บไซต์เข้าคลังความรู้สำเร็จ (' . mb_strlen($text) . ' ตัวอักษร)'
            ]);
        } catch (\Exception $e) {
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'ไม่สามารถดึงข้อมูลจาก URL ได้: ' . $e->getMessage()
            ]);
        }
    }

    public function uploadFile()
    {
        if ($redir = $this->checkAuth()) return $redir;

        $file = $this->request->getFile('doc_file');
        $title = trim($this->request->getPost('title') ?? '');

        if (!$file || !$file->isValid()) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'ไฟล์ไม่ถูกต้อง']);
        }

        $ext = strtolower($file->getClientExtension());
        if (!in_array($ext, ['txt', 'pdf', 'docx', 'csv', 'json'], true)) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'รองรับเฉพาะไฟล์ .txt, .pdf, .docx, .csv']);
        }

        $allowedMimes = [
            'txt' => ['text/plain'],
            'csv' => ['text/plain', 'text/csv', 'application/csv'],
            'json' => ['application/json', 'text/plain'],
            'pdf' => ['application/pdf'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        ];
        if (!in_array(strtolower($file->getMimeType()), $allowedMimes[$ext], true)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'ชนิดไฟล์ไม่ตรงกับนามสกุล']);
        }

        if ($file->getSize() > 10 * 1024 * 1024) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'ไฟล์ต้องมีขนาดไม่เกิน 10 MB']);
        }
        $fullPath = $file->getTempName();
        $content = '';
        if (in_array($ext, ['txt', 'csv', 'json'], true)) {
            $content = file_get_contents($fullPath);
        } elseif ($ext === 'docx') {
            $zip = new \ZipArchive();
            if ($zip->open($fullPath) === true) {
                $entry = $zip->statName('word/document.xml');
                if ($entry && $entry['size'] <= 20 * 1024 * 1024) {
                    $xml = $zip->getFromName('word/document.xml');
                    $xml = preg_replace('/<\/w:p\s*>/u', "\n", $xml);
                    $content = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
                $zip->close();
            }
        } elseif (function_exists('shell_exec')) {
            $content = shell_exec('pdftotext -enc UTF-8 ' . escapeshellarg($fullPath) . ' - 2>/dev/null') ?? '';
        }
        if (!is_string($content) || !mb_check_encoding($content, 'UTF-8') || trim($content) === '') {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'ไม่สามารถอ่านข้อความจากไฟล์ได้ โปรดตรวจสอบไฟล์หรือใช้ไฟล์ข้อความ']);
        }

        $uploadDir = WRITEPATH . 'uploads/knowledge/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0750, true);
        $newName = $file->getRandomName();
        $file->move($uploadDir, $newName);

        $knowledgeModel = new KnowledgeModel();
        $knowledgeModel->insert([
            'title'       => $title ?: $file->getClientName(),
            'source_type' => in_array($ext, ['pdf', 'doc', 'docx']) ? $ext : 'file',
            'file_path'   => 'writable/uploads/knowledge/' . $newName,
            'file_name'   => $file->getClientName(),
            'file_type'   => $ext,
            'file_size'   => $file->getSize(),
            'content'     => $content,
            'char_count'  => mb_strlen($content),
            'status'      => 'on',
        ]);

        return $this->response->setJSON([
            'status'  => 'success',
            'message' => 'อัปโหลดเอกสารเข้าคลังความรู้สำเร็จ'
        ]);
    }

    public function saveText()
    {
        if ($redir = $this->checkAuth()) return $redir;

        $title   = trim($this->request->getPost('title') ?? '');
        $content = trim($this->request->getPost('content') ?? '');

        if (empty($title) || empty($content)) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'กรุณากรอกหัวข้อและเนื้อหา']);
        }

        $knowledgeModel = new KnowledgeModel();
        $knowledgeModel->insert([
            'title'       => $title,
            'source_type' => 'text',
            'content'     => $content,
            'char_count'  => mb_strlen($content),
            'status'      => 'on',
        ]);

        return $this->response->setJSON(['status' => 'success', 'message' => 'บันทึกข้อมูลเรียบร้อย']);
    }

    public function toggle($id)
    {
        if ($redir = $this->checkAuth()) return $redir;

        $knowledgeModel = new KnowledgeModel();
        $item = $knowledgeModel->find($id);
        if (!$item) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'ไม่พบข้อมูล']);
        }

        $newStatus = ($item->status === 'on') ? 'off' : 'on';
        $knowledgeModel->update($id, ['status' => $newStatus]);

        return $this->response->setJSON(['status' => 'success', 'new_status' => $newStatus]);
    }

    public function item($id)
    {
        if ($redir = $this->checkAuth()) return $redir;

        $item = (new KnowledgeModel())->find($id);
        if (!$item) {
            return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'ไม่พบข้อมูล']);
        }

        return $this->response->setJSON([
            'status' => 'success',
            'item' => ['title' => $item->title, 'content' => $item->content],
        ]);
    }

    public function update($id)
    {
        if ($redir = $this->checkAuth()) return $redir;

        $model = new KnowledgeModel();
        if (!$model->find($id)) {
            return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'ไม่พบข้อมูล']);
        }

        $title = trim($this->request->getPost('title') ?? '');
        $content = trim($this->request->getPost('content') ?? '');
        if ($title === '' || $content === '') {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'กรุณากรอกหัวข้อและเนื้อหา']);
        }

        if (!$model->update($id, ['title' => $title, 'content' => $content, 'char_count' => mb_strlen($content)])) {
            return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => 'ไม่สามารถบันทึกข้อมูลได้']);
        }
        return $this->response->setJSON(['status' => 'success', 'message' => 'บันทึกข้อมูลเรียบร้อย']);
    }

    public function delete($id)
    {
        if ($redir = $this->checkAuth()) return $redir;

        $knowledgeModel = new KnowledgeModel();
        $knowledgeModel->delete($id);

        return $this->response->setJSON(['status' => 'success', 'message' => 'ลบข้อมูลสำเร็จ']);
    }
}
