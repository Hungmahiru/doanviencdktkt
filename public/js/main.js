document.addEventListener('DOMContentLoaded', function() {
    const mobileMenuToggle = document.querySelector('.mobile-menu-toggle');
    const nav = document.querySelector('.header .nav-links');
    const body = document.body;

    const closeMobileMenu = () => {
        if (!nav) return;
        nav.classList.remove('open');
        if (mobileMenuToggle) {
            mobileMenuToggle.classList.remove('active');
        }
        body.classList.remove('nav-open');
    };

    if (mobileMenuToggle && nav) {
        mobileMenuToggle.addEventListener('click', function() {
            const isOpen = nav.classList.toggle('open');
            mobileMenuToggle.classList.toggle('active', isOpen);
            body.classList.toggle('nav-open', isOpen);
        });

        nav.querySelectorAll('a, .nav-mobile-link, .nav-mobile-login').forEach(link => {
            link.addEventListener('click', () => {
                if (window.innerWidth <= 768) {
                    closeMobileMenu();
                }
            });
        });
    }

    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            closeMobileMenu();
        }
    });

    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const requiredFields = form.querySelectorAll('[required]');
            let isValid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.style.borderColor = '#ef4444';
                } else {
                    field.style.borderColor = '#e5e7eb';
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                alert('Vui lòng điền đầy đủ thông tin');
            }
        });
    });

    const alertBoxes = document.querySelectorAll('.alert');
    alertBoxes.forEach(alert => {
        setTimeout(() => {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        }, 5000);
    });

    const registerButtons = document.querySelectorAll('.activity-register-btn');
    const statusTabsContainer = document.querySelector('[data-status-tabs]');
    const filterMode = statusTabsContainer ? (statusTabsContainer.dataset.filterMode || 'client') : 'client';
    const activityEmptyState = document.querySelector('[data-activity-empty]');
    const activitiesGrid = document.querySelector('[data-activities-grid]');
    const htmlDecoder = document.createElement('textarea');
    registerButtons.forEach(button => {
        button.addEventListener('click', function() {
            handleActivityRegistration(button);
        });
    });

    const notificationsPanel = document.getElementById('notificationsPanel');
    const openNotificationsBtn = document.getElementById('openNotifications');
    const closeNotificationsBtn = document.getElementById('closeNotifications');
    const notificationsBody = document.getElementById('notificationsBody');
    const notificationsDot = document.getElementById('notificationsDot');
    const notificationsDataEl = document.getElementById('notificationsData');
    const notificationsButtons = new Set();
    const mobileNotificationDots = document.querySelectorAll('.nav-mobile-bell .nav-bell-dot');

    if (openNotificationsBtn) notificationsButtons.add(openNotificationsBtn);
    document.querySelectorAll('[data-open-notifications]').forEach(btn => notificationsButtons.add(btn));

    let notificationsData = [];
    let notificationsEmptyText = 'Không có thông báo.';
    let notificationsLinkLabel = 'Xem chi tiết';

    if (notificationsDataEl) {
        const dataAttr = notificationsDataEl.dataset.notifications || '';
        if (dataAttr) {
            try {
                notificationsData = JSON.parse(dataAttr);
            } catch (_) {
                notificationsData = [];
            }
        }
        if (notificationsDataEl.dataset.emptyText) {
            notificationsEmptyText = notificationsDataEl.dataset.emptyText;
        }
        if (notificationsDataEl.dataset.linkLabel) {
            notificationsLinkLabel = notificationsDataEl.dataset.linkLabel;
        }
    }

    if (notificationsBody) {
        if (notificationsData.length) {
            notificationsBody.innerHTML = notificationsData.map(item => renderNotificationItem(item)).join('');
            if (notificationsDot) notificationsDot.hidden = false;
            mobileNotificationDots.forEach(dot => dot.hidden = false);
        } else {
            notificationsBody.innerHTML = `<div class="notification-empty">${escapeHtml(notificationsEmptyText)}</div>`;
            if (notificationsDot) notificationsDot.hidden = true;
            mobileNotificationDots.forEach(dot => dot.hidden = true);
        }
    }

    function toggleNotifications(open) {
        if (!notificationsPanel) return;
        const shouldOpen = typeof open === 'boolean' ? open : notificationsPanel.hasAttribute('hidden');
        if (shouldOpen) {
            notificationsPanel.removeAttribute('hidden');
            if (notificationsDot) notificationsDot.hidden = true;
            mobileNotificationDots.forEach(dot => dot.hidden = true);
        } else {
            notificationsPanel.setAttribute('hidden', '');
        }
    }

    notificationsButtons.forEach(btn => {
        btn.addEventListener('click', function (event) {
            event.stopPropagation();
            toggleNotifications();
        });
    });

    if (closeNotificationsBtn) {
        closeNotificationsBtn.addEventListener('click', function (event) {
            event.stopPropagation();
            toggleNotifications(false);
        });
    }

    document.addEventListener('click', function (event) {
        if (!notificationsPanel || notificationsPanel.hasAttribute('hidden')) return;
        const isClickInside = notificationsPanel.contains(event.target) || Array.from(notificationsButtons).some(btn => btn.contains(event.target));
        if (!isClickInside) {
            toggleNotifications(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && notificationsPanel && !notificationsPanel.hasAttribute('hidden')) {
            toggleNotifications(false);
        }
    });

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (s) {
            const entityMap = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            };
            return entityMap[s] || s;
        });
    }

    function renderNotificationItem(item) {
        const title = escapeHtml(item.title);
        const body = escapeHtml(item.body);
        const type = escapeHtml(item.type);
        const date = escapeHtml(item.date);
        const hasLink = item.link && typeof item.link === 'string';
        let linkHtml = '';
        if (hasLink) {
            const link = escapeHtml(item.link);
            linkHtml = `<a href="${link}" class="notification-link">${escapeHtml(notificationsLinkLabel)}</a>`;
        }
        return `
            <div class="notification-item">
                ${type ? `<span class="notification-type">${type}</span>` : ''}
                <h5>${title}</h5>
                ${body ? `<p>${body}</p>` : ''}
                ${date ? `<time>${date}</time>` : ''}
                ${linkHtml}
            </div>
        `;
    }

    function decodeHtml(str) {
        if (!str) {
            return '';
        }
        htmlDecoder.innerHTML = str;
        return htmlDecoder.value;
    }

    function getStatusIconMarkup(statusKey, type = 'badge') {
        const sets = window.activityStatusIconSets || {};
        const icons = sets[type] || {};
        return icons[statusKey] || icons.not_joined || '';
    }

    function statusClassFromKey(statusKey) {
        if (statusKey === 'joined') return 'status-approved';
        if (statusKey === 'pending') return 'status-pending';
        return 'status-none';
    }

    function updateStatusBadge(badgeEl, statusKey, labelText, statusClassName) {
        if (!badgeEl) return;
        const normalizedKey = statusKey === 'joined' || statusKey === 'pending' ? statusKey : 'not_joined';
        const resolvedClass = statusClassName && statusClassName.startsWith('status-')
            ? statusClassName
            : statusClassFromKey(normalizedKey);
        badgeEl.className = `status-badge ${resolvedClass}`;
        badgeEl.dataset.statusKey = normalizedKey;
        const iconMarkup = getStatusIconMarkup(normalizedKey, 'badge');
        const label = escapeHtml(labelText || '');
        badgeEl.innerHTML = `
            <span class="status-badge-icon">${iconMarkup}</span>
            <span class="status-badge-text">${label}</span>
        `;
    }

    function updateActivityButton(button, statusKey, labelText) {
        if (!button) return;
        const normalizedKey = statusKey === 'joined' || statusKey === 'pending' ? statusKey : 'not_joined';
        button.classList.remove('is-pending', 'is-joined');
        if (normalizedKey === 'pending') {
            button.classList.add('is-pending');
        } else if (normalizedKey === 'joined') {
            button.classList.add('is-joined');
        }
        let label = typeof labelText === 'string' ? labelText : '';
        if (!label) {
            const initial = button.dataset.initialLabel;
            label = initial ? decodeHtml(initial) : '';
        }
        const iconMarkup = getStatusIconMarkup(normalizedKey, 'badge');
        const safeLabel = escapeHtml(label);
        button.innerHTML = `
            <span class="activity-register-btn-icon">${iconMarkup}</span>
            <span class="activity-register-btn-text">${safeLabel}</span>
        `;
    }

    function updateActivityCardState(card, statusKey, buttonLabel) {
        if (!card) return;
        const normalizedKey = statusKey === 'joined' || statusKey === 'pending' ? statusKey : 'not_joined';
        card.dataset.status = normalizedKey;
        card.classList.remove('status-card-not_joined', 'status-card-pending', 'status-card-joined');
        card.classList.add(`status-card-${normalizedKey}`);

        const iconEl = card.querySelector('[data-status-icon]');
        if (iconEl) {
            iconEl.innerHTML = getStatusIconMarkup(normalizedKey, 'card');
            iconEl.dataset.statusIcon = normalizedKey;
            iconEl.className = `activity-card-icon status-icon-${normalizedKey}`;
        }

        const button = card.querySelector('.activity-register-btn');
        if (button) {
            let computedLabel = buttonLabel;
            if (!computedLabel) {
                if (normalizedKey === 'pending') {
                    computedLabel = window.activityLang?.pending_label || 'Đang chờ duyệt';
                } else if (normalizedKey === 'joined') {
                    computedLabel = window.activityLang?.already_joined || 'Đã tham gia';
                } else {
                    computedLabel = window.activityLang?.register_label || 'Tham gia';
                }
            }
            updateActivityButton(button, normalizedKey, computedLabel);
        }

        updateActivityTabCounts();
        if (filterMode === 'client') {
            applyActivityFilter(getActiveStatusFilter());
        }
    }

    function updateActivityTabCounts() {
        const cards = document.querySelectorAll('.activity-card');
        const counts = {
            all: 0,
            not_joined: 0,
            pending: 0,
            joined: 0
        };

        cards.forEach(card => {
            const statusKey = card.dataset.status || 'not_joined';
            if (Object.prototype.hasOwnProperty.call(counts, statusKey)) {
                counts[statusKey] += 1;
            }
        });

        counts.all = counts.not_joined + counts.pending + counts.joined;

        document.querySelectorAll('[data-count-key]').forEach(span => {
            const key = span.dataset.countKey;
            if (!key || !(key in counts)) return;
            span.textContent = counts[key];
        });
    }

    function normalizeFilter(filter) {
        return filter || 'all';
    }

    function getActiveStatusFilter() {
        if (!statusTabsContainer) {
            return 'all';
        }
        if (filterMode !== 'client') {
            return statusTabsContainer.dataset.activeFilter || 'all';
        }
        const activeBtn = statusTabsContainer.querySelector('.status-tab.is-active');
        return activeBtn ? activeBtn.dataset.filter || 'all' : 'all';
    }

    function setActiveStatusFilter(filter) {
        if (filterMode !== 'client') {
            return;
        }
        if (!statusTabsContainer) {
            applyActivityFilter(filter);
            return;
        }

        const targetButton = statusTabsContainer.querySelector(`[data-filter="${filter}"]`);
        if (!targetButton) {
            return;
        }

        statusTabsContainer.querySelectorAll('[data-filter]').forEach(btn => {
            btn.classList.remove('is-active');
            btn.setAttribute('aria-pressed', 'false');
        });

        targetButton.classList.add('is-active');
        targetButton.setAttribute('aria-pressed', 'true');
        applyActivityFilter(filter);
    }

    function applyActivityFilter(filter) {
        if (filterMode !== 'client') {
            return;
        }
        const normalizedFilter = normalizeFilter(filter);
        const cards = document.querySelectorAll('.activity-card');
        if (!cards.length) {
            if (activityEmptyState) {
                activityEmptyState.hidden = false;
            }
            if (activitiesGrid) {
                activitiesGrid.classList.add('is-hidden');
            }
            return;
        }

        let visibleCount = 0;
        cards.forEach(card => {
            const statusKey = card.dataset.status || 'not_joined';
            const shouldShow =
                normalizedFilter === 'all' ? true : statusKey === normalizedFilter;
            card.hidden = !shouldShow;
            if (shouldShow) {
                visibleCount += 1;
            }
        });

        if (activityEmptyState) {
            activityEmptyState.hidden = visibleCount !== 0;
        }
        if (activitiesGrid) {
            activitiesGrid.classList.toggle('is-hidden', visibleCount === 0);
        }
    }

    function setupActivityFilters() {
        updateActivityTabCounts();
        if (!statusTabsContainer || filterMode !== 'client') {
            return;
        }

        statusTabsContainer.addEventListener('click', function (event) {
            const button = event.target.closest('[data-filter]');
            if (!button) return;
            if (button.classList.contains('is-active')) return;

            setActiveStatusFilter(button.dataset.filter || 'all');
        });

        setActiveStatusFilter(getActiveStatusFilter());
    }

    function handleActivityRegistration(button) {
        const activityId = parseInt(button.dataset.activityId || '0', 10);
        if (!activityId) {
            return;
        }

        const card = button.closest('.activity-card');
        const feedback = card ? card.querySelector('[data-feedback]') : null;
        const statusLabel = card ? card.querySelector('[data-status-label]') : null;
        const joinedDateEl = card ? card.querySelector('[data-joined-date]') : null;

        const setFeedback = (state, options = {}) => {
            if (!feedback) return;
            const {
                message = '',
                code = ''
            } = options;
            let badgeHtml = '';
            if (code) {
                badgeHtml = `<span class="feedback-badge">${escapeHtml(code)}</span>`;
            }

            let title = '';
            let description = '';

            if (state === 'loading') {
                feedback.className = 'activity-feedback loading';
                title = escapeHtml(window.activityLang?.loading_title || 'Đang xử lý...');
                description = escapeHtml(window.activityLang?.loading_desc || 'Vui lòng chờ trong giây lát.');
            } else if (state === 'success') {
                feedback.className = 'activity-feedback success';
                title = escapeHtml(window.activityLang?.success_title || 'Đăng ký thành công!');
                description = escapeHtml(message || window.activityLang?.success_desc || 'Hệ thống sẽ xử lý trong thời gian sớm nhất.');
            } else {
                feedback.className = 'activity-feedback error';
                title = escapeHtml(window.activityLang?.error_title || 'Đăng ký thất bại');
                description = escapeHtml(message || window.activityLang?.error_desc || 'Vui lòng thử lại sau.');
            }

            feedback.innerHTML = `
                <div class="activity-feedback-card ${state}">
                    <div class="activity-feedback-icon"></div>
                    <div class="activity-feedback-text">
                        <strong>${title}</strong>
                        <p>${description}</p>
                        ${badgeHtml}
                    </div>
                </div>
            `;
        };

        if (feedback) {
            setFeedback('loading');
        }

        button.disabled = true;
        button.classList.add('loading');
        const startTime = Date.now();

        const ensureMinimumDelay = () => {
            const elapsed = Date.now() - startTime;
            const remaining = Math.max(0, 1000 - elapsed);
            return new Promise(resolve => setTimeout(resolve, remaining));
        };

        fetch('api/activity_register.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ activity_id: activityId })
        })
        .then(async response => {
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(data.message || 'Đăng ký thất bại');
            }
            await ensureMinimumDelay();
            return data;
        })
        .then(data => {
            const statusState = data.status || 'pending';
            if (statusLabel) {
                updateStatusBadge(statusLabel, statusState, data.status_label || 'Chờ duyệt', data.status_class || 'status-pending');
            }

            if (card) {
                updateActivityCardState(card, statusState, data.button_label || 'Đang chờ duyệt');
                if (statusTabsContainer && statusState !== 'not_joined') {
                    if (filterMode === 'client' && statusState !== getActiveStatusFilter()) {
                        setActiveStatusFilter(statusState);
                    } else if (filterMode !== 'client') {
                        const targetLink = statusTabsContainer.querySelector(`[data-filter="${statusState}"]`);
                        if (targetLink && targetLink.href) {
                            window.location.href = targetLink.href;
                            return;
                        }
                    }
                }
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
                setFeedback('success', {
                    message: data.message,
                    code: data.email_sent ? data.code : ''
                });
                setTimeout(() => {
                    const cardEl = feedback.querySelector('.activity-feedback-card');
                    if (cardEl) {
                        cardEl.classList.add('fade-out');
                        setTimeout(() => {
                            feedback.innerHTML = '';
                        }, 350);
                    }
                }, 2500);
            }

        })
        .catch(async err => {
            await ensureMinimumDelay();
            if (feedback) {
                setFeedback('error', { message: err.message });
            }
            button.disabled = false;
        })
        .finally(() => {
            button.classList.remove('loading');
        });
    }

    setupActivityFilters();
});

