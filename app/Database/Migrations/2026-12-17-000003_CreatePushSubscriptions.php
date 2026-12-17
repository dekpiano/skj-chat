<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePushSubscriptions extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'subscription_id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'agent_id' => ['type' => 'INT', 'unsigned' => true],
            'endpoint' => ['type' => 'TEXT'],
            'public_key' => ['type' => 'VARCHAR', 'constraint' => 255],
            'auth_token' => ['type' => 'VARCHAR', 'constraint' => 255],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('subscription_id', true);
        $this->forge->addKey('agent_id');
        $this->forge->createTable('tb_chat_push_subscriptions', true);
    }

    public function down()
    {
        $this->forge->dropTable('tb_chat_push_subscriptions', true);
    }
}
