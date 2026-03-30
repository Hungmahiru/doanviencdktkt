<div class="page-header">
    <h2><?= $lang['chatbot']['title'] ?></h2>
</div>

<div class="card">
    <div class="card-header">
        <h3><?= $lang['chatbot']['training_title'] ?></h3>
    </div>
    <div class="card-body">
        <p class="chatbot-training-intro"><?= $lang['chatbot']['training_description'] ?></p>

        <form id="chatbotTrainingForm" class="chatbot-training-form">
            <div class="form-row">
                <div class="form-group">
                    <label for="trainingQuestion"><?= $lang['chatbot']['training_question'] ?></label>
                    <input type="text"
                           id="trainingQuestion"
                           name="question"
                           placeholder="<?= htmlspecialchars($lang['chatbot']['training_question_placeholder'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label for="trainingKeywords"><?= $lang['chatbot']['training_keywords'] ?></label>
                    <input type="text"
                           id="trainingKeywords"
                           name="keywords"
                           placeholder="<?= htmlspecialchars($lang['chatbot']['training_keywords_placeholder'], ENT_QUOTES, 'UTF-8') ?>">
                    <small class="form-hint"><?= $lang['chatbot']['training_keywords_hint'] ?></small>
                </div>
            </div>

            <div class="form-group">
                <label for="trainingResponse"><?= $lang['chatbot']['training_response'] ?> <span class="required">*</span></label>
                <textarea id="trainingResponse"
                          name="response"
                          rows="3"
                          required
                          placeholder="<?= htmlspecialchars($lang['chatbot']['training_response_placeholder'], ENT_QUOTES, 'UTF-8') ?>"></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <?= $lang['chatbot']['training_save'] ?>
                </button>
                <button type="reset" class="btn btn-secondary">
                    <?= $lang['chatbot']['training_reset'] ?>
                </button>
            </div>
        </form>

        <div id="chatbotTrainingStatus" class="chatbot-training-status" style="display: none;"></div>

        <div id="chatbotTrainingList"
             class="chatbot-training-list"
             data-empty="<?= htmlspecialchars($lang['chatbot']['training_empty'], ENT_QUOTES, 'UTF-8') ?>">
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const apiUrl = "<?= SecureAccess::buildUrl('api/chatbot_training.php') ?>";
    const form = document.getElementById('chatbotTrainingForm');
    const statusBox = document.getElementById('chatbotTrainingStatus');
    const listContainer = document.getElementById('chatbotTrainingList');

    const messages = {
        success: "<?= addslashes($lang['chatbot']['training_success']) ?>",
        error: "<?= addslashes($lang['chatbot']['training_error']) ?>",
        deleteSuccess: "<?= addslashes($lang['chatbot']['training_delete_success']) ?>",
        deleteConfirm: "<?= addslashes($lang['chatbot']['training_delete_confirm']) ?>"
    };

    let trainingData = [];
    let loading = false;

    const escapeHtml = (value) => {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

    const showStatus = (message, type = 'info') => {
        if (!statusBox) {
            return;
        }
        statusBox.textContent = message;
        statusBox.className = `chatbot-training-status ${type}`;
        statusBox.style.display = message ? 'block' : 'none';
    };

    const renderList = () => {
        if (!listContainer) {
            return;
        }

        if (!Array.isArray(trainingData) || trainingData.length === 0) {
            const emptyText = listContainer.dataset.empty || '';
            listContainer.innerHTML = `<div class="chatbot-training-empty">${escapeHtml(emptyText)}</div>`;
            return;
        }

        const rows = trainingData.map(item => {
            const question = item.question ? escapeHtml(item.question) : '<span class="text-muted">—</span>';
            const keywords = Array.isArray(item.keywords) && item.keywords.length
                ? item.keywords.map(escapeHtml).join(', ')
                : '<span class="text-muted">—</span>';
            const response = escapeHtml(item.response);

            return `
                <tr data-id="${escapeHtml(item.id)}">
                    <td class="chatbot-training-question">${question}</td>
                    <td class="chatbot-training-keywords">${keywords}</td>
                    <td class="chatbot-training-response">${response}</td>
                    <td class="chatbot-training-actions">
                        <button type="button" class="btn btn-link training-delete" data-id="${escapeHtml(item.id)}">✕</button>
                    </td>
                </tr>
            `;
        }).join('');

        listContainer.innerHTML = `
            <div class="table-responsive">
                <table class="data-table chatbot-training-table">
                    <thead>
                        <tr>
                            <th><?= $lang['chatbot']['training_table_question'] ?></th>
                            <th><?= $lang['chatbot']['training_table_keywords'] ?></th>
                            <th><?= $lang['chatbot']['training_table_response'] ?></th>
                            <th><?= $lang['chatbot']['training_table_actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>
        `;
    };

    const fetchTraining = async () => {
        if (loading) {
            return;
        }
        loading = true;
        try {
            showStatus('', 'info');
            const response = await fetch(apiUrl, {
                headers: {
                    'Accept': 'application/json'
                }
            });
            const payload = await response.json();
            trainingData = Array.isArray(payload.data) ? payload.data : [];
        } catch (error) {
            console.error('Load chatbot training failed', error);
        } finally {
            loading = false;
            renderList();
        }
    };

    const submitTraining = async (event) => {
        event.preventDefault();
        if (loading) {
            return;
        }

        const formData = new FormData(form);
        formData.append('action', 'add');

        const responseText = (formData.get('response') || '').toString().trim();
        if (responseText === '') {
            showStatus(messages.error, 'error');
            return;
        }

        loading = true;
        showStatus('⏳ Đang lưu...', 'info');

        try {
            const response = await fetch(apiUrl, {
                method: 'POST',
                body: formData
            });
            const payload = await response.json();
            if (!payload.success) {
                showStatus(payload.message || messages.error, 'error');
                return;
            }

            showStatus(messages.success, 'success');
            form.reset();
            await fetchTraining();
        } catch (error) {
            console.error('Save chatbot training failed', error);
            showStatus(messages.error, 'error');
        } finally {
            loading = false;
        }
    };

    const deleteTraining = async (id) => {
        if (loading || !id) {
            return;
        }
        if (!window.confirm(messages.deleteConfirm)) {
            return;
        }

        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('id', id);

        loading = true;
        showStatus('⏳ Đang xóa...', 'info');

        try {
            const response = await fetch(apiUrl, {
                method: 'POST',
                body: formData
            });
            const payload = await response.json();
            if (!payload.success) {
                showStatus(payload.message || messages.error, 'error');
                return;
            }

            showStatus(messages.deleteSuccess, 'success');
            await fetchTraining();
        } catch (error) {
            console.error('Delete chatbot training failed', error);
            showStatus(messages.error, 'error');
        } finally {
            loading = false;
        }
    };

    if (form) {
        form.addEventListener('submit', submitTraining);
    }

    if (listContainer) {
        listContainer.addEventListener('click', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) {
                return;
            }
            if (target.classList.contains('training-delete')) {
                const id = target.dataset.id || '';
                deleteTraining(id);
            }
        });
    }

    fetchTraining();
});
</script>
