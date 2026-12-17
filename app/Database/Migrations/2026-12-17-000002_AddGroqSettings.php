<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddGroqSettings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('tb_chat_ai_config', [
            'groq_api_key' => ['type' => 'TEXT', 'null' => true],
            'groq_model' => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => 'openai/gpt-oss-20b'],
            'ai_fallback_provider' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('tb_chat_ai_config', ['groq_api_key', 'groq_model', 'ai_fallback_provider']);
    }
}
