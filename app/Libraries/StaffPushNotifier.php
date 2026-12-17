<?php

namespace App\Libraries;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class StaffPushNotifier
{
    public static function notifyIncomingMessage($db, $session, string $message): void
    {
        $public = env('VAPID_PUBLIC_KEY');
        $private = env('VAPID_PRIVATE_KEY');
        if (!$public || !$private || !class_exists(WebPush::class)) return;

        try {
            $push = new WebPush(['VAPID' => ['subject' => env('VAPID_SUBJECT', 'mailto:admin@skj.ac.th'), 'publicKey' => $public, 'privateKey' => $private]]);
            $subscriptions = $db->table('tb_chat_push_subscriptions')->get()->getResult();
            $preview = trim(preg_replace('/\s+/', ' ', $message));
            if ($preview === '') $preview = 'ส่งไฟล์หรือรูปภาพ';
            $unread = (int) ($db->table('tb_chat_sessions')->selectSum('unread_admin_count')->get()->getRow()->unread_admin_count ?? 0);
            $payload = json_encode(['badgeCount' => $unread, 'title' => 'ข้อความใหม่จาก ' . ($session->user_name ?: 'ผู้ติดต่อ'),
                'body' => mb_substr($preview, 0, 120), 'url' => base_url('chat/desk?session=' . $session->session_id)], JSON_UNESCAPED_UNICODE);
            foreach ($subscriptions as $row) {
                $subscription = Subscription::create(['endpoint' => $row->endpoint,
                    'publicKey' => $row->public_key, 'authToken' => $row->auth_token]);
                $push->queueNotification($subscription, $payload);
            }
            foreach ($push->flush() as $report) {
                if (!$report->isSuccess()) {
                    log_message('error', 'Staff push delivery failed: ' . $report->getReason());
                    if ($report->isSubscriptionExpired()) {
                        $db->table('tb_chat_push_subscriptions')->where('endpoint', $report->getEndpoint())->delete();
                    }
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Staff push notification failed: ' . $e->getMessage());
        }
    }
}
