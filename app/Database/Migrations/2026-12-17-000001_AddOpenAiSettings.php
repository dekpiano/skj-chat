<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOpenAiSettings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('tb_chat_ai_config', [
            'openai_api_key' => ['type' => 'TEXT', 'null' => true],
            'openai_model' => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => 'gpt-4o-mini'],
            'ai_fallback_enabled' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('tb_chat_ai_config', ['openai_api_key', 'openai_model', 'ai_fallback_enabled']);
    }
}
