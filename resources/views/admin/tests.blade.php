@extends('layouts.admin')
@section('title','Tests & Questions')
@section('page-title','Tests & Questions')
@section('page-subtitle','Create tests and manage MCQ question banks')
@section('topbar-actions')
    <button type="button" class="btn btn-primary topbar-btn" onclick="openCreateTestModal()">＋ Create Test</button>
@endsection

@section('content')
<style>
.tests-grid {
    display: grid;
    grid-template-columns: 360px 1fr;
    gap: 1.25rem;
}
.test-item-card {
    padding: 0.875rem 1rem;
    border-radius: 10px;
    cursor: pointer;
    transition: background 0.2s, border-color 0.2s;
    margin: 0.25rem 0;
    border: 1px solid transparent;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.65rem;
}
.test-item-card:hover {
    background: rgba(109, 74, 255, 0.04);
}
.test-item-card.selected {
    background: rgba(124, 92, 252, 0.1);
    border-color: rgba(124, 92, 252, 0.25);
}
.test-delete-btn {
    padding: 0.28rem 0.5rem;
    font-size: 0.75rem;
    flex-shrink: 0;
}
@media (max-width: 850px) {
    .tests-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="tests-grid">
    <!-- Tests List -->
    <div class="card" style="height:fit-content">
        <div class="card-header">
            <span class="card-title">🧪 Tests</span>
            <span id="testCountBadge" class="badge badge-purple">0</span>
        </div>
        <div id="testList" style="padding:0.5rem;min-height:200px">
            <div style="text-align:center;padding:2rem;color:var(--text-muted)"><div class="spinner-sm"></div></div>
        </div>
    </div>

    <!-- Questions Panel -->
    <div class="card">
        <div class="card-header">
            <span class="card-title" id="questionPanelTitle">📝 Questions</span>
            <div id="questionActions" style="display:none;gap:0.5rem">
                <button type="button" class="btn btn-outline btn-sm" onclick="openBulkModal()">📤 Bulk Upload (Excel)</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="openModal('addQModal')">＋ Add Question</button>
            </div>
        </div>
        <div id="questionList">
            <div class="empty-state">
                <div class="empty-icon">🧪</div>
                <p>Select a test from the left to see its questions</p>
            </div>
        </div>
    </div>
</div>

<!-- Add Test Modal -->
<div class="modal-backdrop" id="addTestModal">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title">➕ Create Test</span>
            <button type="button" class="modal-close" onclick="closeModal('addTestModal')">×</button>
        </div>
        <div class="modal-body">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Class *</label>
                    <select class="form-control" id="at-class" onchange="cascadeTestModal('class')">
                        <option value="">Select class…</option>
                        @foreach(range(1, 10) as $c)
                        <option value="{{ $c }}">Class {{ $c }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Subject *</label>
                    <select class="form-control" id="at-subject" onchange="cascadeTestModal('subject')" disabled>
                        <option value="">Select class first…</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Chapter *</label>
                <select class="form-control" id="at-chapter" disabled>
                    <option value="">Select subject first…</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Test Title *</label>
                <input type="text" class="form-control" id="at-title" placeholder="e.g. Bengali Chapter 1 Test">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Pass Marks *</label>
                    <input type="number" class="form-control" id="at-pass" value="10" min="1">
                </div>
                <div class="form-group">
                    <label class="form-label">Duration (minutes) *</label>
                    <input type="number" class="form-control" id="at-duration" value="20" min="1">
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('addTestModal')">Cancel</button>
            <button type="button" class="btn btn-primary" id="btnCreateTest" onclick="createTest()">Create Test</button>
        </div>
    </div>
</div>

<!-- Add Single Question Modal -->
<div class="modal-backdrop" id="addQModal">
    <div class="modal" style="max-width:580px">
        <div class="modal-header">
            <span class="modal-title">➕ Add Question</span>
            <button type="button" class="modal-close" onclick="closeModal('addQModal')">×</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label class="form-label">Question Text *</label>
                <textarea class="form-control" id="q-text" rows="2" placeholder="Enter the question…"></textarea>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Option A *</label>
                    <input type="text" class="form-control" id="q-a" placeholder="Option A">
                </div>
                <div class="form-group">
                    <label class="form-label">Option B *</label>
                    <input type="text" class="form-control" id="q-b" placeholder="Option B">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Option C *</label>
                    <input type="text" class="form-control" id="q-c" placeholder="Option C">
                </div>
                <div class="form-group">
                    <label class="form-label">Option D *</label>
                    <input type="text" class="form-control" id="q-d" placeholder="Option D">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Correct Option *</label>
                    <select class="form-control" id="q-correct">
                        <option value="a">A</option><option value="b">B</option>
                        <option value="c">C</option><option value="d">D</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Marks</label>
                    <input type="number" class="form-control" id="q-marks" value="1" min="1">
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('addQModal')">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="addQuestion()">Add Question</button>
        </div>
    </div>
</div>

<!-- Bulk Upload Modal -->
<div class="modal-backdrop" id="bulkModal">
    <div class="modal" style="max-width:560px">
        <div class="modal-header">
            <span class="modal-title">📤 Bulk Question Upload (Excel)</span>
            <button type="button" class="modal-close" onclick="closeModal('bulkModal')">×</button>
        </div>
        <div class="modal-body">
            <div style="background:rgba(109,74,255,0.06);border:1px solid rgba(109,74,255,0.2);border-radius:12px;padding:1rem;margin-bottom:1.1rem">
                <div style="font-size:0.85rem;font-weight:700;color:var(--text);margin-bottom:0.35rem">Step 1: Download the Excel Template</div>
                <p style="font-size:0.78rem;color:var(--text-secondary);margin-bottom:0.75rem;line-height:1.5">
                    Fill your MCQ questions in the <strong>Questions</strong> sheet using columns:
                    <code>question_text</code>, <code>option_a</code>, <code>option_b</code>, <code>option_c</code>, <code>option_d</code>, <code>correct_option</code> (<code>a</code>/<code>b</code>/<code>c</code>/<code>d</code>), <code>marks</code>, <code>sort_order</code>.
                </p>
                <button type="button" class="btn btn-outline btn-sm" id="btnDownloadTemplate" onclick="downloadQuestionTemplate()">
                    📥 Download Excel Template (.xlsx)
                </button>
            </div>

            <div class="form-group" style="margin-bottom:0.75rem">
                <label class="form-label">Step 2: Upload Filled Excel File (.xlsx or .csv) *</label>
                <input type="file" class="form-control" id="bulk-excel-file" accept=".xlsx,.csv" onchange="onBulkFileChange()">
                <div id="bulk-file-info" style="font-size:0.76rem;color:var(--text-muted);margin-top:0.35rem">
                    Maximum 1,000 questions per upload (max 5 MB).
                </div>
            </div>

            <div id="bulk-upload-errors" style="display:none;background:#FEF2F2;border:1px solid #FECACA;color:#991B1B;border-radius:10px;padding:0.75rem 0.9rem;font-size:0.78rem;line-height:1.5;max-height:160px;overflow-y:auto"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('bulkModal')">Cancel</button>
            <button type="button" class="btn btn-primary" id="btnBulkUpload" onclick="bulkUpload()">Upload Questions</button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
let selectedTestId = null;
let allClassSubjects = [];
let activeClasses = [];
let testsById = new Map();

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

async function initTestsPage() {
    await Promise.all([
        loadDropdownData(),
        loadTests(),
    ]);
}

async function loadDropdownData() {
    try {
        const [classesRes, csRes] = await Promise.all([
            api('GET', '/admin/classes?status=active').catch(() => ({ data: [] })),
            api('GET', '/admin/class-subjects/all'),
        ]);
        activeClasses = classesRes?.data || [];
        allClassSubjects = csRes?.data || [];

        if (activeClasses.length > 0) {
            const clsSelect = document.getElementById('at-class');
            clsSelect.innerHTML = '<option value="">Select class…</option>' +
                activeClasses.map(ac => `<option value="${ac.class_level}">${escapeHtml(ac.display_name || ac.name || `Class ${ac.class_level}`)}</option>`).join('');
        }
    } catch (e) {
        toast('Failed to load classes/subjects: ' + e.message, 'error');
    }
}

function openCreateTestModal() {
    document.getElementById('at-class').value = '';
    const subSel = document.getElementById('at-subject');
    const chpSel = document.getElementById('at-chapter');
    subSel.innerHTML = '<option value="">Select class first…</option>';
    subSel.disabled = true;
    chpSel.innerHTML = '<option value="">Select subject first…</option>';
    chpSel.disabled = true;
    document.getElementById('at-title').value = '';
    document.getElementById('at-pass').value = '10';
    document.getElementById('at-duration').value = '20';
    openModal('addTestModal');
}

async function cascadeTestModal(step) {
    const cls = document.getElementById('at-class').value;
    const sub = document.getElementById('at-subject');
    const chp = document.getElementById('at-chapter');

    if (step === 'class') {
        sub.innerHTML = '<option value="">Select subject…</option>';
        chp.innerHTML = '<option value="">Select subject first…</option>';
        chp.disabled = true;

        if (!cls) {
            sub.innerHTML = '<option value="">Select class first…</option>';
            sub.disabled = true;
            return;
        }

        const subjects = allClassSubjects.filter(cs => String(cs.class_level) === String(cls));
        sub.innerHTML = '<option value="">Select subject…</option>' +
            subjects.map(s => `<option value="${s.subject_id}">${escapeHtml(s.subject_name)}</option>`).join('');
        sub.disabled = false;
    } else if (step === 'subject') {
        chp.innerHTML = '<option value="">Select chapter…</option>';
        if (!cls || !sub.value) {
            chp.innerHTML = '<option value="">Select subject first…</option>';
            chp.disabled = true;
            return;
        }

        chp.innerHTML = '<option value="">Loading chapters…</option>';
        chp.disabled = true;

        try {
            const res = await api('GET', `/admin/class-subjects/${cls}/chapters?subject_id=${sub.value}`);
            const chapters = res.data || [];
            chp.innerHTML = chapters.length
                ? '<option value="">Select chapter…</option>' + chapters.map(c => `<option value="${c.id}">${escapeHtml(c.title)}</option>`).join('')
                : '<option value="">No chapters found for this subject</option>';
            chp.disabled = chapters.length === 0;
        } catch (e) {
            chp.innerHTML = '<option value="">Failed to load chapters</option>';
            toast('Could not load chapters: ' + e.message, 'error');
        }
    }
}

async function loadTests() {
    try {
        const res = await api('GET', '/admin/tests?per_page=100');
        const tests = Array.isArray(res.data) ? res.data : (Array.isArray(res.data?.data) ? res.data.data : []);
        const total = res.meta?.total ?? tests.length;
        document.getElementById('testCountBadge').textContent = total;

        testsById = new Map();
        tests.forEach(t => testsById.set(t.id, t));

        document.getElementById('testList').innerHTML = tests.length ? tests.map(t => {
            const clsLabel = t.chapter?.class_level ? `Class ${t.chapter.class_level}` : '';
            const subLabel = t.chapter?.subject?.name || '';
            const chapLabel = t.chapter?.title || '';
            const metaParts = [clsLabel, subLabel, chapLabel].filter(Boolean).join(' · ');

            return `
                <div onclick="selectTest(${t.id})" id="titem-${t.id}" class="test-item-card ${selectedTestId === t.id ? 'selected' : ''}">
                    <div style="flex:1;min-width:0">
                        <div style="font-size:0.875rem;font-weight:600;margin-bottom:0.25rem">${escapeHtml(t.title)}</div>
                        ${metaParts ? `<div style="font-size:0.72rem;color:var(--text-muted);margin-bottom:0.35rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${escapeHtml(metaParts)}</div>` : ''}
                        <div style="display:flex;gap:0.4rem;align-items:center;flex-wrap:wrap">
                            <span class="badge badge-neutral">${t.questions_count || 0} Q</span>
                            <span class="badge badge-neutral">${t.total_marks || 0} marks</span>
                            <span class="badge badge-neutral">${t.duration_minutes}min</span>
                        </div>
                    </div>
                    <button type="button" class="btn btn-danger btn-sm test-delete-btn" onclick="event.stopPropagation(); deleteTest(${t.id})" title="Delete test">🗑️</button>
                </div>
            `;
        }).join('') : '<div style="text-align:center;padding:2rem;color:var(--text-muted)">No tests yet. Create one!</div>';
    } catch (e) {
        toast('Failed to load tests: ' + e.message, 'error');
    }
}

function selectTest(id) {
    const test = testsById.get(id);
    selectedTestId = id;
    document.querySelectorAll('.test-item-card').forEach(el => el.classList.remove('selected'));
    const el = document.getElementById('titem-' + id);
    if (el) el.classList.add('selected');
    document.getElementById('questionPanelTitle').textContent = `📝 ${test?.title || 'Test'} — Questions`;
    document.getElementById('questionActions').style.display = 'flex';
    loadQuestions(id);
}

async function loadQuestions(testId) {
    document.getElementById('questionList').innerHTML = '<div style="text-align:center;padding:2rem"><div class="spinner-sm"></div></div>';
    try {
        const res = await api('GET', `/admin/tests/${testId}`);
        const test = res.data;
        const questions = test?.questions || [];

        const questionsHtml = questions.length
            ? questions.map((q, idx) => `
                <div style="padding:0.9rem 1rem;border:1px solid var(--border-light);border-radius:10px;margin-bottom:0.65rem;background:#fff">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:0.75rem">
                        <div style="font-size:0.86rem;font-weight:600;color:var(--text)">${idx + 1}. ${escapeHtml(q.question_text)}</div>
                        <div style="display:flex;align-items:center;gap:0.4rem;flex-shrink:0">
                            <span class="badge badge-purple">${q.marks || 1} mark${(q.marks || 1) > 1 ? 's' : ''}</span>
                            <button type="button" class="btn btn-danger btn-sm" style="padding:0.2rem 0.45rem;font-size:0.7rem" onclick="deleteQuestion(${q.id})" title="Delete question">🗑️</button>
                        </div>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.35rem 1rem;margin-top:0.5rem;font-size:0.78rem;color:var(--text-secondary)">
                        <div>A) ${escapeHtml(q.option_a)}</div>
                        <div>B) ${escapeHtml(q.option_b)}</div>
                        <div>C) ${escapeHtml(q.option_c)}</div>
                        <div>D) ${escapeHtml(q.option_d)}</div>
                    </div>
                </div>
            `).join('')
            : `<div style="font-size:0.82rem;color:var(--text-muted);padding:1.25rem;text-align:center;border:1px dashed var(--border-light);border-radius:10px;margin-bottom:1rem">No questions added yet. Add a question or bulk upload JSON.</div>`;

        document.getElementById('questionList').innerHTML = `
            <div style="padding:1.25rem">
                <div style="background:rgba(124,92,252,0.08);border:1px solid rgba(124,92,252,0.2);border-radius:12px;padding:1rem 1.25rem;margin-bottom:1rem">
                    <div style="font-size:0.875rem;color:var(--text-secondary)">
                        📊 <strong>${test?.total_marks || 0}</strong> total marks ·
                        <strong>${test?.duration_minutes || 0}</strong> minutes ·
                        Pass at <strong>${test?.pass_marks || 0}</strong> ·
                        <strong>${questions.length}</strong> question${questions.length === 1 ? '' : 's'}
                    </div>
                </div>
                ${questionsHtml}
                <div style="font-size:0.8rem;color:var(--text-muted);padding:0.85rem 1rem;background:var(--bg-surface);border-radius:10px;line-height:1.6">
                    ℹ️ Questions are stored securely. <strong>Correct answers are never exposed to students</strong> during tests — scoring happens server-side only.
                </div>
            </div>`;
    } catch (e) {
        document.getElementById('questionList').innerHTML = `<div style="padding:2rem;text-align:center;color:var(--danger)">Failed to load questions: ${escapeHtml(e.message)}</div>`;
    }
}

async function createTest() {
    const classLevel = document.getElementById('at-class').value;
    const subjectId = document.getElementById('at-subject').value;
    const chapterId = document.getElementById('at-chapter').value;
    const title = document.getElementById('at-title').value.trim();
    const passMarks = parseInt(document.getElementById('at-pass').value, 10);
    const duration = parseInt(document.getElementById('at-duration').value, 10);

    if (!classLevel || !subjectId || !chapterId) {
        toast('Please select Class, Subject, and Chapter.', 'error');
        return;
    }
    if (!title) {
        toast('Please enter a test title.', 'error');
        return;
    }
    if (!passMarks || passMarks < 1 || !duration || duration < 1) {
        toast('Pass marks and duration must be at least 1.', 'error');
        return;
    }

    const btn = document.getElementById('btnCreateTest');
    btn.disabled = true;
    btn.textContent = 'Creating…';

    try {
        const res = await api('POST', '/admin/tests', {
            chapter_id: parseInt(chapterId, 10),
            title,
            total_marks: passMarks * 2,
            pass_marks: passMarks,
            duration_minutes: duration,
        });
        toast('Test created! Now add questions.', 'success');
        closeModal('addTestModal');
        await loadTests();
        if (res.data?.id) {
            selectTest(res.data.id);
        }
    } catch (e) {
        toast(e.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Create Test';
    }
}

async function deleteTest(id) {
    const test = testsById.get(id);
    const label = test?.title ? `"${test.title}"` : 'this test';
    if (!confirm(`Are you sure you want to delete ${label}? All its questions will also be removed.`)) return;

    try {
        await api('DELETE', `/admin/tests/${id}`);
        toast('Test deleted successfully.', 'success');

        if (selectedTestId === id) {
            selectedTestId = null;
            document.getElementById('questionPanelTitle').textContent = '📝 Questions';
            document.getElementById('questionActions').style.display = 'none';
            document.getElementById('questionList').innerHTML = `
                <div class="empty-state">
                    <div class="empty-icon">🧪</div>
                    <p>Select a test from the left to see its questions</p>
                </div>`;
        }

        await loadTests();
    } catch (e) {
        toast('Failed to delete test: ' + e.message, 'error');
    }
}

async function deleteQuestion(questionId) {
    if (!confirm('Delete this question?')) return;
    try {
        await api('DELETE', `/admin/questions/${questionId}`);
        toast('Question deleted.', 'success');
        await loadTests();
        if (selectedTestId) {
            await loadQuestions(selectedTestId);
        }
    } catch (e) {
        toast('Failed to delete question: ' + e.message, 'error');
    }
}

async function addQuestion() {
    if (!selectedTestId) { toast('Please select a test first.', 'error'); return; }
    try {
        await api('POST', `/admin/tests/${selectedTestId}/questions`, { questions: [{
            question_text: document.getElementById('q-text').value,
            option_a: document.getElementById('q-a').value,
            option_b: document.getElementById('q-b').value,
            option_c: document.getElementById('q-c').value,
            option_d: document.getElementById('q-d').value,
            correct_option: document.getElementById('q-correct').value,
            marks: parseInt(document.getElementById('q-marks').value, 10),
        }]});
        toast('Question added!', 'success');
        closeModal('addQModal');
        document.getElementById('q-text').value = '';
        document.getElementById('q-a').value = '';
        document.getElementById('q-b').value = '';
        document.getElementById('q-c').value = '';
        document.getElementById('q-d').value = '';
        await loadTests();
        await loadQuestions(selectedTestId);
    } catch (e) { toast(e.message, 'error'); }
}

function openBulkModal() {
    if (!selectedTestId) {
        toast('Please select a test first.', 'error');
        return;
    }
    const fileInput = document.getElementById('bulk-excel-file');
    fileInput.value = '';
    document.getElementById('bulk-file-info').textContent = 'Maximum 1,000 questions per upload (max 5 MB).';
    const errBox = document.getElementById('bulk-upload-errors');
    errBox.style.display = 'none';
    errBox.innerHTML = '';
    openModal('bulkModal');
}

function onBulkFileChange() {
    const file = document.getElementById('bulk-excel-file').files[0];
    const info = document.getElementById('bulk-file-info');
    const errBox = document.getElementById('bulk-upload-errors');
    errBox.style.display = 'none';
    errBox.innerHTML = '';

    if (file) {
        const sizeKb = Math.max(1, Math.round(file.size / 1024));
        info.textContent = `Selected: ${file.name} (${sizeKb} KB)`;
    } else {
        info.textContent = 'Maximum 1,000 questions per upload (max 5 MB).';
    }
}

async function downloadQuestionTemplate() {
    const btn = document.getElementById('btnDownloadTemplate');
    btn.disabled = true;
    const prevText = btn.textContent;
    btn.textContent = '⏳ Downloading…';

    try {
        const res = await fetch(`${API}/admin/questions/template`, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${TOKEN}`,
                'Accept': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            },
        });
        if (!res.ok) {
            const errJson = await res.json().catch(() => ({}));
            throw new Error(errJson.message || `Download failed (${res.status})`);
        }
        const blob = await res.blob();
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'vidyamission_questions_template.xlsx';
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.URL.revokeObjectURL(url);
        toast('Excel template downloaded.', 'success');
    } catch (e) {
        toast('Template download failed: ' + e.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = prevText;
    }
}

async function bulkUpload() {
    if (!selectedTestId) { toast('Please select a test first.', 'error'); return; }
    const fileInput = document.getElementById('bulk-excel-file');
    const file = fileInput.files[0];
    const errBox = document.getElementById('bulk-upload-errors');
    errBox.style.display = 'none';
    errBox.innerHTML = '';

    if (!file) {
        toast('Please select an Excel (.xlsx or .csv) file to upload.', 'error');
        return;
    }

    const formData = new FormData();
    formData.append('file', file);

    const btn = document.getElementById('btnBulkUpload');
    btn.disabled = true;
    btn.textContent = 'Uploading…';

    try {
        const res = await fetch(`${API}/admin/tests/${selectedTestId}/questions`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${TOKEN}`,
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: formData,
        });
        const json = await res.json().catch(() => ({}));

        if (!res.ok) {
            if (res.status === 401 && json.code === 'SESSION_REPLACED') {
                alert(json.message || 'Session expired. Please log in again.');
                window.location.href = '/admin/login';
                return;
            }
            const fieldErrors = json.errors ? Object.values(json.errors).flat().filter(Boolean) : [];
            if (fieldErrors.length > 0) {
                errBox.innerHTML = fieldErrors.map(msg => `<div>• ${escapeHtml(msg)}</div>`).join('');
                errBox.style.display = 'block';
                throw new Error(fieldErrors[0]);
            }
            throw new Error(json.message || `Upload failed (${res.status})`);
        }

        toast(json.message || 'Questions uploaded successfully!', 'success');
        closeModal('bulkModal');
        await loadTests();
        await loadQuestions(selectedTestId);
    } catch (e) {
        toast('Bulk upload failed: ' + e.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Upload Questions';
    }
}

window._pageInit = () => initTestsPage();
</script>
@endsection
