(function() {
    if (typeof window.activityStatusIconSets === 'undefined' || typeof window.activityLang === 'undefined') {
        return;
    }

    const activityRegisterButtons = document.querySelectorAll('.activity-register-btn');
    
    activityRegisterButtons.forEach(button => {
        if (button.dataset.registered === 'true') {
            return;
        }
        
        button.addEventListener('click', function() {
            const activityId = this.dataset.activityId;
            const activityName = this.dataset.activityName || '';
            const activityDate = this.dataset.activityDate || '';
            
            if (!activityId) {
                return;
            }
            
            const card = this.closest('.activity-card');
            const feedback = card ? card.querySelector('[data-feedback]') : null;
            
            this.disabled = true;
            this.classList.add('loading');
            
            fetch('api/activity_register.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    activity_id: parseInt(activityId, 10)
                })
            })
            .then(response => response.json())
            .then(data => {
                this.dataset.registered = 'true';
                
                const statusBadge = card ? card.querySelector('.status-badge') : null;
                const statusLabel = statusBadge ? statusBadge.querySelector('.status-badge-text') : null;
                const joinedDateEl = card ? card.querySelector('[data-joined-date]') : null;
                
                if (statusBadge && statusLabel) {
                    statusBadge.className = 'status-badge ' + (data.status_class || 'status-pending');
                    statusLabel.textContent = data.status_label || window.activityLang.pending_label;
                }
                
                if (joinedDateEl) {
                    joinedDateEl.textContent = data.joined_text || '';
                    joinedDateEl.style.display = data.joined_text ? 'inline-flex' : 'none';
                } else if (card && data.joined_text) {
                    const meta = card.querySelector('.activity-card-meta');
                    if (meta) {
                        const info = document.createElement('span');
                        info.className = 'activity-meta-info';
                        info.dataset.joinedDate = '';
                        info.textContent = data.joined_text;
                        meta.appendChild(info);
                    }
                }
                
                if (feedback) {
                    const feedbackCard = document.createElement('div');
                    feedbackCard.className = 'activity-feedback-card success';
                    feedbackCard.innerHTML = `
                        <div class="activity-feedback-icon">✓</div>
                        <div class="activity-feedback-content">
                            <div class="activity-feedback-title">${window.activityLang.success_title}</div>
                            <div class="activity-feedback-message">${data.message || window.activityLang.success_desc}</div>
                            ${data.code ? `<div class="activity-feedback-code">Mã xác nhận: <strong>${data.code}</strong></div>` : ''}
                        </div>
                    `;
                    feedback.innerHTML = '';
                    feedback.appendChild(feedbackCard);
                    
                    setTimeout(() => {
                        feedbackCard.classList.add('fade-out');
                        setTimeout(() => {
                            feedback.innerHTML = '';
                        }, 350);
                    }, 2500);
                }
                
                this.textContent = data.button_label || window.activityLang.pending_label;
                this.disabled = data.status === 'approved';
            })
            .catch(err => {
                if (feedback) {
                    const feedbackCard = document.createElement('div');
                    feedbackCard.className = 'activity-feedback-card error';
                    feedbackCard.innerHTML = `
                        <div class="activity-feedback-icon">✗</div>
                        <div class="activity-feedback-content">
                            <div class="activity-feedback-title">${window.activityLang.error_title}</div>
                            <div class="activity-feedback-message">${err.message || window.activityLang.error_desc}</div>
                        </div>
                    `;
                    feedback.innerHTML = '';
                    feedback.appendChild(feedbackCard);
                }
                this.disabled = false;
            })
            .finally(() => {
                this.classList.remove('loading');
            });
        });
    });
})();

