const banchModal = document.getElementById('addBanchModal');
const banchForm = document.querySelector('#addBanchModal form');
const banchModalTitle = document.getElementById('banchModalTitle');
const banchSubmitBtn = document.getElementById('banchSubmitBtn');
const banchIdInput = document.getElementById('banchIdInput');
const banchNameInput = document.getElementById('banchNameInput');
const banchBirthdayInput = document.getElementById('banchBirthdayInput');
const banchPositionInput = document.getElementById('banchPositionInput');
const banchPhoneInput = document.getElementById('banchPhoneInput');
const banchImageInput = document.getElementById('banchImageInput');
const banchImageHint = document.getElementById('banchImageHint');
const banchCurrentImageWrapper = document.getElementById('banchCurrentImageWrapper');
const banchCurrentImageName = document.getElementById('banchCurrentImageName');
const banchCurrentImageInput = document.getElementById('banchCurrentImageInput');

if (typeof window.ensureModalVisible !== 'function') {
    window.ensureModalVisible = function (modalId) {
        if (typeof showModal === 'function') {
            showModal(modalId);
        } else {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.add('active');
            }
        }
    };
}

if (typeof window.ensureModalHidden !== 'function') {
    window.ensureModalHidden = function (modalId) {
        if (typeof closeModal === 'function') {
            closeModal(modalId);
        } else {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.remove('active');
            }
        }
    };
}

function updateBanchImageInfo(path) {
    if (!banchCurrentImageWrapper || !banchCurrentImageName) {
        return;
    }
    if (path) {
        banchCurrentImageWrapper.style.display = 'block';
        banchCurrentImageName.textContent = path;
        if (banchImageHint) {
            banchImageHint.style.display = 'block';
        }
    } else {
        banchCurrentImageWrapper.style.display = 'none';
        banchCurrentImageName.textContent = '';
        if (banchImageHint) {
            banchImageHint.style.display = 'none';
        }
    }
}

function resetBanchFormMode() {
    if (banchForm) {
        banchForm.reset();
    }
    if (banchModalTitle) {
        banchModalTitle.textContent = banchLang.addTitle;
    }
    if (banchSubmitBtn) {
        banchSubmitBtn.name = 'add_banch';
        banchSubmitBtn.textContent = banchLang.submitAdd;
    }
    if (banchIdInput) {
        banchIdInput.value = '';
    }
    if (banchCurrentImageInput) {
        banchCurrentImageInput.value = '';
    }
    updateBanchImageInfo('');
}

function openAddBanchModal() {
    resetBanchFormMode();
    ensureModalVisible('addBanchModal');
}

function openEditBanchModal(trigger) {
    if (!trigger) {
        return;
    }
    resetBanchFormMode();
    const id = trigger.getAttribute('data-id') || '';
    const name = trigger.getAttribute('data-name') || '';
    const birthday = trigger.getAttribute('data-birthday') || '';
    const position = trigger.getAttribute('data-position') || '';
    const phone = trigger.getAttribute('data-phone') || '';
    const imagePath = trigger.getAttribute('data-image') || '';

    if (banchModalTitle) {
        banchModalTitle.textContent = banchLang.editTitle;
    }
    if (banchSubmitBtn) {
        banchSubmitBtn.name = 'update_banch';
        banchSubmitBtn.textContent = banchLang.submitUpdate;
    }
    if (banchIdInput) {
        banchIdInput.value = id;
    }
    if (banchNameInput) {
        banchNameInput.value = name;
    }
    if (banchBirthdayInput) {
        banchBirthdayInput.value = birthday;
    }
    if (banchPositionInput) {
        banchPositionInput.value = position;
    }
    if (banchPhoneInput) {
        banchPhoneInput.value = phone;
    }
    if (banchImageInput) {
        banchImageInput.value = '';
    }
    if (banchCurrentImageInput) {
        banchCurrentImageInput.value = imagePath;
    }
    updateBanchImageInfo(imagePath);
    ensureModalVisible('addBanchModal');
}

function closeBanchModal() {
    ensureModalHidden('addBanchModal');
    resetBanchFormMode();
}

if (banchModal) {
    banchModal.addEventListener('click', function (event) {
        if (event.target === banchModal) {
            closeBanchModal();
        }
    });
}

window.openAddBanchModal = openAddBanchModal;
window.openEditBanchModal = openEditBanchModal;
window.closeBanchModal = closeBanchModal;
resetBanchFormMode();

function toggleSelectAllBanch(source) {
    const checkboxes = document.querySelectorAll('.banch-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = source.checked;
    });
    updateDeleteButtonBanch();
}

function updateDeleteButtonBanch() {
    const selected = document.querySelectorAll('.banch-checkbox:checked');
    const deleteBtn = document.getElementById('deleteSelectedBanch');
    const exportBtn = document.getElementById('exportSelectedBanch');
    
    if (deleteBtn) {
        const defaultText = deleteBtn.dataset.default;
        if (selected.length > 0) {
            deleteBtn.classList.remove('disabled');
            deleteBtn.innerHTML = `
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                ${defaultText} (${selected.length})`;
        } else {
            deleteBtn.classList.add('disabled');
            deleteBtn.innerHTML = `
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                ${defaultText}`;
        }
    }
    
    if (exportBtn) {
        const exportLabel = exportBtn.querySelector('.quick-action-label');
        if (exportLabel) {
            if (selected.length > 0) {
                exportBtn.classList.remove('disabled');
                exportLabel.textContent = `Xuất Excel đã chọn (${selected.length})`;
            } else {
                exportBtn.classList.add('disabled');
                exportLabel.textContent = 'Xuất Excel đã chọn';
            }
        }
    }
}

function syncCheckboxesBanch(checkbox) {
    const banchId = checkbox.dataset.banchId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('banchBulkForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${banchId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${banchId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = banchId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (deleteCheckbox) {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedBanch() {
    const exportBtn = document.getElementById('exportSelectedBanch');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.banch-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một thành viên ban chấp hành để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.banch-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxesBanch(cb);
    });
});

function deleteSelectedBanch() {
    const button = document.getElementById('deleteSelectedBanch');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (typeof confirmDeleteSelectedText !== 'undefined' && confirm(confirmDeleteSelectedText)) {
        document.getElementById('banchBulkForm').submit();
    }
}

function deleteSingleBanch(id) {
    if (typeof confirmDeleteText !== 'undefined' && confirm(confirmDeleteText)) {
        document.getElementById('deleteBanchId').value = id;
        document.getElementById('deleteBanchForm').submit();
    }
}

document.addEventListener('click', function () {
    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    document.querySelectorAll('.filter-panel').forEach(panel => panel.classList.remove('active'));
});

function toggleQuickActions(event, menuId) {
    event.stopPropagation();
    const menu = document.getElementById(menuId);
    document.querySelectorAll('.quick-actions-menu').forEach(item => {
        if (item !== menu) {
            item.classList.remove('active');
        }
    });
    menu.classList.toggle('active');
}

function toggleFilter(event, filterId) {
    event.stopPropagation();
    const panel = document.getElementById(filterId);
    document.querySelectorAll('.filter-panel').forEach(item => {
        if (item !== panel) {
            item.classList.remove('active');
        }
    });
    panel.classList.toggle('active');
}

