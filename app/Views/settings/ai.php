<?= $this->extend('layout/main') ?>

<?= $this->section('content') ?>
<div class="container-fluid p-4">
    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="fa-solid fa-robot text-info me-2"></i>ตั้งค่า AI Assistant</h4>
            <p class="text-muted small mb-0">ปรับแต่งการทำงานของบอท "น้องกุหลาบ" ผู้ช่วยอัจฉริยะในการตอบแชทนักเรียนและผู้ปกครอง</p>
        </div>
        <div>
            <button type="button" class="btn btn-outline-primary btn-sm rounded-pill" data-bs-toggle="modal" data-bs-target="#testAiModal">
                <i class="fa-solid fa-flask me-1"></i> ทดสอบการตอบของ AI
            </button>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 bg-white p-4">
                <form id="aiSettingsForm" onsubmit="saveAiConfig(event)">
                    <!-- Status Toggle -->
                    <div class="d-flex align-items-center justify-content-between p-3 bg-light rounded-3 mb-4">
                        <div>
                            <div class="fw-semibold text-dark">เปิดใช้งาน AI Chatbot</div>
                            <div class="text-muted small">ให้ AI ตอบข้อความอัตโนมัติเมื่อผู้ใช้ทักเข้ามา และไม่มีเจ้าหน้าที่กดรับช่วงต่อ</div>
                        </div>
                        <div class="form-check form-switch fs-4 mb-0">
                            <input class="form-check-input" type="checkbox" name="ai_status" value="on" <?= (($aiConfig->ai_status ?? 'off') === 'on') ? 'checked' : '' ?>>
                        </div>
                    </div>

                    <?php $activeProvider = $aiConfig->ai_provider ?? 'gemini'; $fallbackProvider = $aiConfig->ai_fallback_provider ?? ($activeProvider === 'gemini' ? 'openai' : 'gemini'); ?>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6"><label class="form-label fw-semibold" for="aiProvider">ผู้ให้บริการหลัก</label>
                            <select class="form-select" id="aiProvider" name="ai_provider">
                                <option value="gemini" <?= $activeProvider === 'gemini' ? 'selected' : '' ?>>Google Gemini</option>
                                <option value="openai" <?= $activeProvider === 'openai' ? 'selected' : '' ?>>OpenAI (ChatGPT)</option>
                                <option value="groq" <?= $activeProvider === 'groq' ? 'selected' : '' ?>>Groq</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-end"><div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="aiFallback" name="ai_fallback_enabled" value="on" <?= !empty($aiConfig->ai_fallback_enabled) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="aiFallback">สลับไปใช้ผู้ให้บริการสำรองอัตโนมัติ</label>
                        </div></div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="aiFallbackProvider">ผู้ให้บริการสำรอง</label><select class="form-select" id="aiFallbackProvider" name="ai_fallback_provider">
                            <option value="gemini" <?= $fallbackProvider === 'gemini' ? 'selected' : '' ?>>Google Gemini</option>
                            <option value="openai" <?= $fallbackProvider === 'openai' ? 'selected' : '' ?>>OpenAI (ChatGPT)</option>
                            <option value="groq" <?= $fallbackProvider === 'groq' ? 'selected' : '' ?>>Groq</option>
                        </select></div>
                    </div>
                    <p class="text-muted small">เมื่อเปิดตัวสำรอง ระบบจะลองผู้ให้บริการสำรองที่เลือกเมื่อบริการหลักตอบไม่ได้ ต้องตั้งค่า API key ทั้งสองบริการ และเลือกบริการไม่ซ้ำกัน</p>
                    <h6 class="fw-bold mt-4 mb-2">การเชื่อมต่อผู้ให้บริการ</h6>
                    <p class="text-muted small">ตั้งค่าแต่ละบริการในแถบด้านล่าง แล้วกดบันทึกเพื่อบันทึกทุกแถบพร้อมกัน</p>
                    <ul class="nav nav-pills gap-2 mb-3" role="tablist" aria-label="ตั้งค่าผู้ให้บริการ AI" style="--bs-nav-pills-link-active-bg: var(--skj-pink); --bs-nav-link-color: var(--skj-pink-dark);">
                        <li class="nav-item" role="presentation"><button class="nav-link <?= $activeProvider === 'gemini' ? 'active' : '' ?>" id="gemini-tab" data-bs-toggle="pill" data-bs-target="#gemini-panel" type="button" role="tab" aria-controls="gemini-panel" aria-selected="<?= $activeProvider === 'gemini' ? 'true' : 'false' ?>">Google Gemini</button></li>
                        <li class="nav-item" role="presentation"><button class="nav-link <?= $activeProvider === 'openai' ? 'active' : '' ?>" id="openai-tab" data-bs-toggle="pill" data-bs-target="#openai-panel" type="button" role="tab" aria-controls="openai-panel" aria-selected="<?= $activeProvider === 'openai' ? 'true' : 'false' ?>">OpenAI (ChatGPT)</button></li>
                        <li class="nav-item" role="presentation"><button class="nav-link <?= $activeProvider === 'groq' ? 'active' : '' ?>" id="groq-tab" data-bs-toggle="pill" data-bs-target="#groq-panel" type="button" role="tab" aria-controls="groq-panel" aria-selected="<?= $activeProvider === 'groq' ? 'true' : 'false' ?>">Groq</button></li>
                    </ul>
                    <div class="tab-content border rounded-4 p-3 mb-4">
                    <section class="tab-pane fade <?= $activeProvider === 'gemini' ? 'show active' : '' ?>" id="gemini-panel" role="tabpanel" aria-labelledby="gemini-tab" tabindex="0">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="geminiApiKeyInput">Google Gemini API Key</label>
                        <div class="input-group">
                            <input type="password" id="geminiApiKeyInput" name="ai_api_key" class="form-control font-monospace" value="<?= esc($aiConfig->ai_api_key ?? '', 'attr') ?>" autocomplete="new-password" placeholder="AIzaSy...">
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('geminiApiKeyInput')" aria-label="แสดงหรือซ่อน Gemini API key">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                        <div class="form-text small">สามารถรับ API Key ได้ฟรีจาก <a href="https://aistudio.google.com/app/apikey" target="_blank" class="text-decoration-none">Google AI Studio</a></div>
                    </div>

                    <!-- Model Selection -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">รุ่นโมเดล (Gemini Model)</label>
                        <select name="ai_model" class="form-select">
                            <option value="gemini-3.5-flash" <?= (($aiConfig->ai_model ?? 'gemini-3.5-flash') === 'gemini-3.5-flash') ? 'selected' : '' ?>>Gemini 3.5 Flash (เสถียร รวดเร็ว แนะนำสำหรับการใช้งานจริง)</option>
                            <option value="gemini-3.5-flash-lite" <?= (($aiConfig->ai_model ?? '') === 'gemini-3.5-flash-lite') ? 'selected' : '' ?>>Gemini 3.5 Flash Lite (ความเร็วสูง ประหยัดทรัพยากร)</option>
                            <option value="gemini-flash-latest" <?= (($aiConfig->ai_model ?? '') === 'gemini-flash-latest') ? 'selected' : '' ?>>Gemini Flash Latest (อัปเดตโมเดลล่าสุดอัตโนมัติจาก Google)</option>
                            <option value="gemini-3.1-flash-lite" <?= (($aiConfig->ai_model ?? '') === 'gemini-3.1-flash-lite') ? 'selected' : '' ?>>Gemini 3.1 Flash Lite (รุ่นสำรองเบาพิเศษ)</option>
                        </select>
                    </div>
                    </section>
                    <section class="tab-pane fade <?= $activeProvider === 'openai' ? 'show active' : '' ?>" id="openai-panel" role="tabpanel" aria-labelledby="openai-tab" tabindex="0">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small" for="openaiKey">OpenAI API Key</label>
                            <div class="input-group"><input type="password" id="openaiKey" name="openai_api_key" class="form-control font-monospace" autocomplete="new-password" placeholder="<?= !empty($aiConfig->openai_api_key) ? 'ตั้งค่าแล้ว — เว้นว่างเพื่อใช้ค่าเดิม' : 'sk-...' ?>"><button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('openaiKey')" aria-label="แสดงหรือซ่อน OpenAI API key"><i class="fa-regular fa-eye"></i></button></div>
                            <div class="form-text">ใช้ OpenAI API key ซึ่งแยกจากบัญชี ChatGPT และอาจมีค่าใช้จ่ายตามการใช้งาน</div>
                        </div>
                        <div class="mb-3"><label class="form-label fw-semibold small" for="openaiModel">OpenAI Model</label><input class="form-control font-monospace" id="openaiModel" name="openai_model" value="<?= esc($aiConfig->openai_model ?? 'gpt-4o-mini') ?>"></div>
                    </section>
                    <section class="tab-pane fade <?= $activeProvider === 'groq' ? 'show active' : '' ?>" id="groq-panel" role="tabpanel" aria-labelledby="groq-tab" tabindex="0">
                        <div class="mb-3"><label class="form-label fw-semibold small" for="groqKey">Groq API Key</label><div class="input-group"><input type="password" id="groqKey" name="groq_api_key" class="form-control font-monospace" autocomplete="new-password" placeholder="<?= !empty($aiConfig->groq_api_key) ? 'ตั้งค่าแล้ว — เว้นว่างเพื่อใช้ค่าเดิม' : 'gsk_...' ?>"><button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('groqKey')" aria-label="แสดงหรือซ่อน Groq API key"><i class="fa-regular fa-eye"></i></button></div><div class="form-text">รับ API key จาก <a href="https://console.groq.com/keys" target="_blank" rel="noopener noreferrer">Groq Console</a> และตรวจสอบโควตาตามแผนของบัญชี</div></div>
                        <div class="mb-3"><label class="form-label fw-semibold small" for="groqModel">Groq Model</label><input class="form-control font-monospace" id="groqModel" name="groq_model" value="<?= esc($aiConfig->groq_model ?? 'openai/gpt-oss-20b') ?>"></div>
                    </section>
                    </div>

                    <!-- System Prompt -->
                    <h6 class="fw-bold mb-3">การตั้งค่าร่วม</h6>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">คำสั่งหลักและการกำหนดบทบาท (System Prompt / Persona)</label>
                        <textarea name="ai_system_prompt" class="form-control small font-monospace" rows="12"><?= esc($aiConfig->ai_system_prompt ?? '') ?></textarea>
                        <div class="form-text small">กำหนดบุคลิก กฎการตอบ และแนวทางการแนะนำเบอร์ติดต่อของสถานศึกษา</div>
                    </div>

                    <!-- Advanced Parameters -->
                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <label class="form-label fw-semibold small">Temperature (ความคิดสร้างสรรค์: 0.0 - 1.0)</label>
                            <input type="number" step="0.1" min="0" max="1" name="ai_temperature" class="form-control" value="<?= esc($aiConfig->ai_temperature ?? 0.7) ?>">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label fw-semibold small">Max Output Tokens (ความยาวสูงสุดคำตอบ)</label>
                            <input type="number" step="1" min="100" max="8192" name="ai_max_tokens" class="form-control" value="<?= esc($aiConfig->ai_max_tokens ?? 500) ?>">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary rounded-pill px-4" style="background: var(--skj-pink); border-color: var(--skj-pink);">
                        <i class="fa-solid fa-floppy-disk me-1"></i> บันทึกการตั้งค่า
                    </button>
                </form>
            </div>
        </div>

        <!-- Sidebar Info -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 bg-white p-4 mb-4">
                <h6 class="fw-bold mb-3"><i class="fa-solid fa-lightbulb text-warning me-2"></i>เคล็ดลับการตั้งค่าบอท</h6>
                <ul class="text-secondary small ps-3 mb-0" style="line-height: 1.8;">
                    <li>ระบบจะนำข้อมูลจากคลังความรู้แนบส่งให้ผู้ให้บริการ AI ที่เลือกประมวลผลในทุกคำถาม</li>
                    <li>หากผู้ดูแลระบบตอบแชทด้วยตนเอง บอทจะพักการทำงานอัตโนมัติในเซสชันนั้นทันที</li>
                    <li>แนะนำให้ตั้งเบอร์โทรศัพท์ของโรงเรียนและเวลาทำการไว้ใน System Prompt เพื่อให้บอทส่งต่อเรื่องสำคัญได้อย่างถูกต้อง</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Test AI Response -->
<div class="modal fade" id="testAiModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-flask text-primary me-2"></i>ทดสอบการตอบของ AI</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold" for="testAiProvider">ผู้ให้บริการที่ต้องการทดสอบ</label>
                    <select id="testAiProvider" class="form-select">
                        <option value="configured">ตามการตั้งค่าหลักและตัวสำรอง</option>
                        <option value="gemini">Google Gemini เท่านั้น</option>
                        <option value="openai">OpenAI เท่านั้น</option>
                        <option value="groq">Groq เท่านั้น</option>
                    </select>
                    <div class="form-text">ใช้ API key และโมเดลที่บันทึกไว้ การเลือกทดสอบรายบริการจะไม่สลับไปตัวสำรองและไม่เปลี่ยนการตั้งค่าหลัก</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold" for="testAiPromptInput">คำถามทดสอบ</label>
                    <div class="input-group">
                        <input type="text" id="testAiPromptInput" class="form-control" value="โรงเรียนเปิดรับสมัคร ม.1 ช่วงไหน และต้องเตรียมเอกสารอะไรบ้างครับ">
                        <button class="btn btn-primary" id="runAiTestBtn" type="button" onclick="runAiTest()" style="background: var(--skj-pink); border-color: var(--skj-pink);">
                            <i class="fa-solid fa-paper-plane me-1"></i> ทดสอบส่ง
                        </button>
                    </div>
                </div>

                <div class="p-3 bg-light rounded-3 border" style="min-height: 140px;">
                    <div class="fw-semibold text-secondary small mb-2"><i class="fa-solid fa-robot me-1"></i> คำตอบจาก AI:</div>
                    <div id="testAiResultArea" class="small text-dark" style="white-space: pre-wrap;">คลิกปุ่ม "ทดสอบส่ง" เพื่อดูผลการตอบ...</div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

<script>
    function togglePasswordVisibility(inputId) {
        const input = document.getElementById(inputId);
        input.type = input.type === 'password' ? 'text' : 'password';
    }

    function saveAiConfig(e) {
        e.preventDefault();
        const form = e.target;
        if (document.getElementById('aiFallback').checked && document.getElementById('aiProvider').value === document.getElementById('aiFallbackProvider').value) {
            Swal.fire('ตรวจสอบข้อมูล', 'กรุณาเลือกผู้ให้บริการสำรองให้ต่างจากผู้ให้บริการหลัก', 'warning');
            return;
        }
        const groqModel = document.getElementById('groqModel');
        if (!/^[a-zA-Z0-9._\/-]{1,100}$/.test(groqModel.value.trim())) {
            bootstrap.Tab.getOrCreateInstance(document.getElementById('groq-tab')).show();
            Swal.fire('ตรวจสอบข้อมูล', 'กรุณาระบุชื่อ Groq Model ให้ถูกต้อง', 'warning');
            return;
        }
        const model = document.getElementById('openaiModel');
        if (!/^[a-zA-Z0-9._-]{1,100}$/.test(model.value.trim())) {
            bootstrap.Tab.getOrCreateInstance(document.getElementById('openai-tab')).show();
            model.focus();
            Swal.fire('ตรวจสอบข้อมูล', 'กรุณาระบุชื่อ OpenAI Model ให้ถูกต้อง', 'warning');
            return;
        }
        const submitBtn = form.querySelector('button[type="submit"]');
        if (window.setButtonLoading) window.setButtonLoading(submitBtn, true, 'กำลังบันทึก...');
        const formData = new FormData(form);

        Swal.fire({ title: 'กำลังบันทึก...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        fetch(`${BASE_URL}/settings/ai/save`, { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (window.setButtonLoading) window.setButtonLoading(submitBtn, false);
                if (data.status === 'success') {
                    Swal.fire('บันทึกสำเร็จ', data.message, 'success');
                } else {
                    Swal.fire('เกิดข้อผิดพลาด', data.message, 'error');
                }
            })
            .catch(() => {
                if (window.setButtonLoading) window.setButtonLoading(submitBtn, false);
                Swal.fire('เกิดข้อผิดพลาด', 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', 'error');
            });
    }

    function runAiTest() {
        const prompt = document.getElementById('testAiPromptInput').value.trim();
        if (!prompt) return;

        const btn = document.getElementById('runAiTestBtn');
        if (window.setButtonLoading) window.setButtonLoading(btn, true, 'กำลังส่ง...');

        const resultArea = document.getElementById('testAiResultArea');
        resultArea.textContent = 'กำลังสอบถาม AI...';

        const formData = new FormData();
        formData.append('prompt', prompt);
        formData.append('provider', document.getElementById('testAiProvider').value);

        fetch(`${BASE_URL}/settings/ai/test`, { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (window.setButtonLoading) window.setButtonLoading(btn, false);
                if (data.status === 'success') {
                    resultArea.innerText = `[${data.provider}]\n${data.reply}`;
                } else {
                    resultArea.textContent = `ผิดพลาด: ${data.message}`;
                }
            })
            .catch(err => {
                if (window.setButtonLoading) window.setButtonLoading(btn, false);
                resultArea.innerHTML = `<span class="text-danger">ไม่สามารถเชื่อมต่อได้</span>`;
            });
    }
</script>
<?= $this->endSection() ?>
