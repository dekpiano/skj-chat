<?php

namespace App\Controllers;

class PushNotifications extends BaseController
{
    public function status()
    {
        if ($redir = $this->checkAuth()) return $redir;
        $data = $this->request->getJSON(true) ?? [];
        $endpoint = $data['endpoint'] ?? '';
        $registered = is_string($endpoint) && $endpoint !== '' && $this->db->table('tb_chat_push_subscriptions')
            ->where('agent_id', $this->currentAgent->agent_id)->where('endpoint', $endpoint)->countAllResults() > 0;
        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['registered' => $registered]);
    }

    public function publicKey()
    {
        if ($redir = $this->checkAuth()) return $redir;
        return $this->response->setJSON(['publicKey' => env('VAPID_PUBLIC_KEY', '')]);
    }

    public function subscribe()
    {
        if ($redir = $this->checkAuth()) return $redir;
        $data = $this->request->getJSON(true) ?? [];
        $endpoint = $data['endpoint'] ?? '';
        $key = $data['keys'] ?? [];
        if (!filter_var($endpoint, FILTER_VALIDATE_URL) || empty($key['p256dh']) || empty($key['auth'])) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => 'Invalid subscription']);
        }
        $table = $this->db->table('tb_chat_push_subscriptions');
        $existing = $table->where('agent_id', $this->currentAgent->agent_id)->where('endpoint', $endpoint)->get()->getRow();
        $row = ['agent_id' => $this->currentAgent->agent_id, 'endpoint' => $endpoint,
            'public_key' => $key['p256dh'], 'auth_token' => $key['auth'], 'updated_at' => date('Y-m-d H:i:s')];
        if ($existing) $table->where('subscription_id', $existing->subscription_id)->update($row);
        else { $row['created_at'] = date('Y-m-d H:i:s'); $table->insert($row); }
        return $this->response->setJSON(['status' => 'success']);
    }

    public function unsubscribe()
    {
        if ($redir = $this->checkAuth()) return $redir;
        $data = $this->request->getJSON(true) ?? [];
        $endpoint = $data['endpoint'] ?? '';
        if ($endpoint !== '') $this->db->table('tb_chat_push_subscriptions')->where('agent_id', $this->currentAgent->agent_id)->where('endpoint', $endpoint)->delete();
        return $this->response->setJSON(['status' => 'success']);
    }
}
