// d:\Code\note.foto\assets\js\app.js
const originalFetch = window.fetch;
window.fetch = function() {
    let [resource, config] = arguments;
    if (config === undefined) config = {};
    if (config.method && config.method.toUpperCase() === 'POST' && window.APP_CONFIG && window.APP_CONFIG.csrfToken) {
        if (!config.headers) config.headers = {};
        if (config.headers instanceof Headers) {
            config.headers.append('X-CSRF-Token', window.APP_CONFIG.csrfToken);
        } else {
            config.headers['X-CSRF-Token'] = window.APP_CONFIG.csrfToken;
        }
    }
    return originalFetch(resource, config);
};

document.addEventListener('DOMContentLoaded', () => {
    // --- GLOBAL LOGIC (Runs on all pages) ---
    const themeToggle = document.getElementById('themeToggle');
    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const currentTheme = document.documentElement.getAttribute('data-theme');
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', newTheme);
            localStorage.setItem('theme', newTheme);
            // Cập nhật icon ngay lập tức (dùng global function từ head script)
            if (typeof syncThemeIcon === 'function') syncThemeIcon(newTheme);
            
            // Đồng bộ Jodit Editor theme nếu có
            if (window.mainJoditEditor) {
                const joditTheme = newTheme === 'dark' ? 'dark' : 'default';
                try {
                    window.mainJoditEditor.options.theme = joditTheme;
                    window.mainJoditEditor.e.fire('theme', joditTheme);
                    
                    const joditContainer = window.mainJoditEditor.container;
                    if (joditContainer) {
                        if (newTheme === 'dark') {
                            joditContainer.classList.add('jodit_theme_dark');
                            joditContainer.classList.remove('jodit_theme_default');
                        } else {
                            joditContainer.classList.add('jodit_theme_default');
                            joditContainer.classList.remove('jodit_theme_dark');
                        }
                    }
                } catch(e) {}
            }
        });
    }

    const fontToggle = document.getElementById('fontToggle');
    if (fontToggle) {
        fontToggle.addEventListener('click', () => {
            const fonts = ['sans', 'serif', 'mono'];
            const currentFont = document.documentElement.getAttribute('data-note-font') || 'sans';
            let nextIndex = (fonts.indexOf(currentFont) + 1) % fonts.length;
            const newFont = fonts[nextIndex];
            
            if (newFont === 'sans') {
                document.documentElement.removeAttribute('data-note-font');
                localStorage.removeItem('note_font');
            } else {
                document.documentElement.setAttribute('data-note-font', newFont);
                localStorage.setItem('note_font', newFont);
            }
        });
    }

    const btnLogin = document.getElementById('btnLogin');
    const loginModal = document.getElementById('loginModal');
    if (btnLogin && loginModal) {
        btnLogin.addEventListener('click', () => {
            loginModal.classList.remove('hidden');
        });
    }

    const tabs = document.querySelectorAll('.tab');
    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            const targetId = tab.dataset.target;
            if(document.getElementById('loginForm')) document.getElementById('loginForm').classList.add('hidden');
            if(document.getElementById('registerForm')) document.getElementById('registerForm').classList.add('hidden');
            if(document.getElementById(targetId)) document.getElementById(targetId).classList.remove('hidden');
        });
    });

    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const res = await fetch('api/auth.php?action=login', {
                method: 'POST',
                body: JSON.stringify(Object.fromEntries(fd))
            });
            const result = await res.json();
            if(result.success) {
                window.location.reload();
            } else alert(result.message);
        });
    }

    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const res = await fetch('api/auth.php?action=register', {
                method: 'POST',
                body: JSON.stringify(Object.fromEntries(fd))
            });
            const result = await res.json();
            if(result.success) {
                window.location.reload();
            } else alert(result.message);
        });
    }

    // Modal Close Buttons (Global)
    document.querySelectorAll('.close').forEach(btn => {
        btn.addEventListener('click', function() {
            this.closest('.modal').classList.add('hidden');
        });
    });

    // Dừng lại nếu đang ở Trang tĩnh (Static Page)
    if (window.APP_CONFIG.isStaticPage) {
        return;
    }

    // --- NOTE SPECIFIC LOGIC ---
    const slugInput = document.getElementById('slugInput');
    const btnChangeSlug = document.getElementById('btnChangeSlug');
    if (btnChangeSlug && slugInput) {
        btnChangeSlug.addEventListener('click', () => renameSlug());
    }
    const passwordInput = document.getElementById('notePassword');
    const saveStatus = document.getElementById('saveStatus');
    const imageGallery = document.getElementById('imageGallery');
    const notesContainer = document.getElementById('notesContainer');
    const btnAddNoteBlock = document.getElementById('btnAddNoteBlock');
    const titleInput = document.getElementById('noteTitle');
    
    let saveTimeout = null;
    let currentSlug = window.APP_CONFIG.slug;
    let isLocked = false;
    // Track note state for permission checks
    let noteState = { hasPassword: false, isOwned: false, isOwner: false, ownerName: '', canEdit: true };

    // --- UTILS ---
    function getCleanUrl(suffix = '') {
        let base = window.location.origin + window.location.pathname;
        if (base.endsWith('/')) base = base.slice(0, -1);
        if (base.endsWith('index.php')) base = base.replace('/index.php', '');
        
        // Ngăn chặn lỗi lặp /Yw6G/Yw6G nếu URL hiện tại đã là Clean URL
        const slugPart = '/' + currentSlug;
        if (base.endsWith(slugPart)) {
            base = base.substring(0, base.length - slugPart.length);
        }
        
        return base + '/' + currentSlug + suffix;
    }

    // --- INIT ---
    if (currentSlug) {
        // Thử tự động mở khóa bằng password đã lưu
        const storedPwd = (() => {
            try {
                const unlocked = JSON.parse(localStorage.getItem('unlocked_notes') || '{}');
                const entry = unlocked[currentSlug];
                if (entry && entry.exp > Date.now()) return atob(entry.pwd);
            } catch(e) {}
            return '';
        })();
        if (storedPwd) window.APP_CONFIG.unlockPassword = storedPwd;
        loadNote(storedPwd);
    }

    document.getElementById('btnSave').addEventListener('click', saveNote);
    const btnNew = document.getElementById('btnNew');
    if(btnNew) {
        btnNew.addEventListener('click', () => {
            window.location.href = 'index.php';
        });
    }

    async function saveNote() {
        if (isLocked) return;
        saveStatus.textContent = 'Đang lưu...';
        
        const textareas = document.querySelectorAll('.editor-block');
        const contents = Array.from(textareas).map(t => {
            if (t.dataset.type === 'markdown') return '[MD-WIDGET:]\n' + t.value;
            return t.value;
        });

        // Thu thập tên từng block
        const blockLabels = Array.from(document.querySelectorAll('.note-block')).map(b => {
            const labelEl = b.querySelector('.note-label-text');
            return labelEl ? (labelEl.dataset.customLabel || '') : '';
        });

        let title = '';
        if (titleInput) {
            title = titleInput.value.trim();
            if (!title && contents.length > 0 && contents[0].trim()) {
                const firstLine = contents[0].trim().split('\n')[0];
                title = firstLine.substring(0, 100);
                titleInput.value = title;
            }
        }
        
        const bioBgColor = document.getElementById('bioBgColor') ? document.getElementById('bioBgColor').value : '#ffffff';
        const bioTextColor = document.getElementById('bioTextColor') ? document.getElementById('bioTextColor').value : '#333333';

        const payloadObj = { 
            title: title, 
            blocks: contents, 
            blockLabels: blockLabels,
            bioBgColor: bioBgColor,
            bioTextColor: bioTextColor
        };

        const data = {
            slug: currentSlug,
            content: JSON.stringify(payloadObj),
            password: passwordInput ? passwordInput.value : '',
            password_hint: document.getElementById('notePasswordHint') ? document.getElementById('notePasswordHint').value : '',
            custom_slug: currentSlug, 
            verify_password: window.APP_CONFIG.unlockPassword || '',
            is_readonly: document.getElementById('noteReadonly') ? (document.getElementById('noteReadonly').checked ? 1 : 0) : null
        };

        try {
            const res = await fetch('api/save_note.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            });
            const result = await res.json();
            
            if (result.success) {
                saveStatus.textContent = 'Đã lưu ✓';
                if (!currentSlug && result.data.slug) {
                    currentSlug = result.data.slug;
                    slugInput.value = currentSlug;
                    window.history.pushState({}, '', getCleanUrl());
                }
            } else {
                saveStatus.textContent = 'Lỗi: ' + result.message;
                alert(result.message);
            }
        } catch (e) {
            saveStatus.textContent = 'Lỗi mạng!';
        }
    }

    // --- ĐỔI ĐƯỜNG DẪN (RENAME SLUG) ---
    async function renameSlug() {
        const newSlug = slugInput.value.trim().replace(/[^a-zA-Z0-9-]/g, '');
        if (!newSlug) { alert('Vui lòng nhập đường dẫn mới.'); return; }
        if (newSlug === currentSlug) { alert('Đường dẫn không thay đổi.'); return; }
        if (!currentSlug) { alert('Hãy lưu ghi chú trước khi đổi link.'); return; }

        if (!confirm(`Đổi đường dẫn từ "${currentSlug}" sang "${newSlug}"?`)) {
            slugInput.value = currentSlug;
            return;
        }

        saveStatus.textContent = 'Đang đổi link...';
        // Tính URL redirect TRƯỚC khi thay currentSlug để tránh lỗi xxx/yyy
        let base = window.location.origin + window.location.pathname;
        if (base.endsWith('/')) base = base.slice(0, -1);
        if (base.endsWith('index.php')) base = base.replace('/index.php', '');
        const oldSlugPart = '/' + currentSlug;
        if (base.endsWith(oldSlugPart)) {
            base = base.substring(0, base.length - oldSlugPart.length);
        }
        const redirectUrl = base + '/' + newSlug;

        try {
            const res = await fetch('api/save_note.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    slug: currentSlug,
                    content: '',
                    custom_slug: newSlug,
                    action: 'rename',
                    verify_password: window.APP_CONFIG.unlockPassword || ''
                })
            });
            const result = await res.json();
            if (result.success) {
                alert(`Đã đổi thành công! Chuyển sang: ${newSlug}`);
                window.location.href = redirectUrl;
            } else {
                alert('Lỗi: ' + result.message);
                slugInput.value = currentSlug;
            }
        } catch(e) {
            alert('Lỗi mạng!');
            slugInput.value = currentSlug;
        }
    }

    async function loadNote(pwd = '') {
        try {
            let result;
            if (!pwd && window.APP_CONFIG.initialNoteData) {
                result = { success: true, data: window.APP_CONFIG.initialNoteData };
                window.APP_CONFIG.initialNoteData = null; // consume it once
            } else {
                const fetchOptions = pwd ? {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `password=${encodeURIComponent(pwd)}`
                } : {};
                const res = await fetch(`api/get_note.php?slug=${currentSlug}`, fetchOptions);
                result = await res.json();
            }
            
            if (result.success) {
                if (result.data.is_locked) {
                    document.getElementById('passwordOverlay').classList.remove('hidden');
                    isLocked = true;

                    // Show hint
                    const hintEl = document.getElementById('passwordHintText');
                    if (result.data.password_hint) {
                        hintEl.querySelector('span').textContent = result.data.password_hint;
                        hintEl.classList.remove('hidden');
                    } else {
                        hintEl.classList.add('hidden');
                    }

                    // Show owner info
                    const ownerEl = document.getElementById('noteOwnerInfo');
                    if (result.data.owner_name) {
                        ownerEl.textContent = 'Note sở hữu bởi: ' + result.data.owner_name;
                        ownerEl.classList.remove('hidden');
                    } else {
                        ownerEl.classList.add('hidden');
                    }

                    // Show error if wrong password or lockout
                    const errEl = document.getElementById('unlockErrorMsg');
                    const btnUnlock = document.getElementById('btnUnlock');
                    const inputUnlock = document.getElementById('unlockPassword');

                    if (result.data.is_locked_out) {
                        errEl.textContent = '❌ ' + result.data.lockout_message;
                        errEl.classList.remove('hidden');
                        if (btnUnlock) btnUnlock.disabled = true;
                        if (inputUnlock) inputUnlock.disabled = true;
                    } else if (result.data.wrong_password) {
                        errEl.textContent = '❌ Sai mật khẩu, vui lòng thử lại.';
                        errEl.classList.remove('hidden');
                        if (btnUnlock) btnUnlock.disabled = false;
                        if (inputUnlock) inputUnlock.disabled = false;
                    } else {
                        errEl.classList.add('hidden');
                        if (btnUnlock) btnUnlock.disabled = false;
                        if (inputUnlock) inputUnlock.disabled = false;
                    }
                } else {
                    document.getElementById('passwordOverlay').classList.add('hidden');
                    isLocked = false;
                    
                    // Reset inputs if unlocked successfully
                    const btnUnlock = document.getElementById('btnUnlock');
                    const inputUnlock = document.getElementById('unlockPassword');
                    if (btnUnlock) btnUnlock.disabled = false;
                    if (inputUnlock) inputUnlock.disabled = false;
                    
                    // Update note state
                    noteState.hasPassword = !!result.data.has_password;
                    noteState.isOwned = !!result.data.is_owned;
                    noteState.isOwner = !!result.data.is_owner;
                    noteState.ownerName = result.data.owner_name || '';
                    noteState.canEdit = result.data.can_edit !== false;
                    
                    if (window.location.search.includes('preview=1')) {
                        noteState.canEdit = false;
                        if (window.APP_CONFIG && window.APP_CONFIG.initialNoteData) {
                            window.APP_CONFIG.initialNoteData.is_readonly = 1;
                        }
                    }
                    updateMenuVisibility();
                    
                    let contents = [''];
                    let title = '';
                    let blockLabels = [];
                    if (result.data.content) {
                        try {
                            const parsed = JSON.parse(result.data.content);
                            title = parsed.title || '';
                            blockLabels = parsed.blockLabels || [];
                            if (parsed.blocks && Array.isArray(parsed.blocks)) {
                                contents = parsed.blocks;
                            } else {
                                contents = [result.data.content];
                            }
                        } catch (e) {
                            contents = [result.data.content];
                        }
                    }
                    contents = contents.map(c => c ? c.replace(/(https?:\/\/[^\s]+)/g, "$1") : '');
                    
                    if (result.data.expires_at) {
                        window.APP_CONFIG.expires_at = result.data.expires_at;
                    } else {
                        window.APP_CONFIG.expires_at = null;
                    }

                    if (titleInput) titleInput.value = title;
                    renderNoteBlocks(contents, blockLabels);
                    renderImages(result.data.images);
                    updateStats();
                }
            } else {
                // Note không tồn tại (note mới) → cho phép viết bình thường, KHÔNG hiện màn hình mật khẩu
                const msg = result.message || '';
                const isNoteNotFound = msg.includes('không tồn tại') || msg.includes('Missing slug') || msg.includes('đã bị xóa') || msg.includes('hết hạn');
                if (!isNoteNotFound) {
                    // Lỗi thực sự (không phải note mới) — hiển thị thông báo
                    document.getElementById('passwordOverlay').classList.remove('hidden');
                    isLocked = true;
                    const errEl = document.getElementById('unlockErrorMsg');
                    const btnUnlock = document.getElementById('btnUnlock');
                    const inputUnlock = document.getElementById('unlockPassword');
                    if (errEl) {
                        errEl.textContent = '❌ ' + msg;
                        errEl.classList.remove('hidden');
                        if (btnUnlock) btnUnlock.disabled = true;
                        if (inputUnlock) inputUnlock.disabled = true;
                    } else {
                        alert(msg);
                    }
                } else {
                    // Note chưa tồn tại → khởi tạo ô soạn thảo trống để người dùng bắt đầu viết
                    document.getElementById('passwordOverlay').classList.add('hidden');
                    isLocked = false;
                    renderNoteBlocks(['']);
                }
            }

        } catch (e) {
            console.error(e);
        }
    }

    // --- UNLOCK PASSWORD ---
    function doUnlock() {
        const pwd = document.getElementById('unlockPassword').value;
        if (!pwd) return;
        window.APP_CONFIG.unlockPassword = pwd;
        if (pwd && currentSlug) {
            const unlocked = JSON.parse(localStorage.getItem('unlocked_notes') || '{}');
            unlocked[currentSlug] = { pwd: btoa(pwd), exp: Date.now() + 15 * 24 * 60 * 60 * 1000 };
            localStorage.setItem('unlocked_notes', JSON.stringify(unlocked));
        }
        loadNote(pwd);
    }
    document.getElementById('btnUnlock').addEventListener('click', doUnlock);
    document.getElementById('unlockPassword').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); doUnlock(); }
    });

    // Tự động mở khóa nếu đã lưu mật khẩu trước đó
    function getStoredPassword() {
        try {
            const unlocked = JSON.parse(localStorage.getItem('unlocked_notes') || '{}');
            const entry = unlocked[currentSlug];
            if (entry && entry.exp > Date.now()) {
                return atob(entry.pwd);
            }
            if (entry) { delete unlocked[currentSlug]; localStorage.setItem('unlocked_notes', JSON.stringify(unlocked)); }
        } catch(e) {}
        return '';
    }

    // --- COPY LINK & QR CODE ---
    document.getElementById('btnCopyLink').addEventListener('click', () => {
        const url = getCleanUrl();
        navigator.clipboard.writeText(url);
        alert('Đã copy link!');
    });

    const qrModal = document.getElementById('qrModal');
    function openQR() {
        if (!currentSlug) {
            alert('Vui lòng tạo ghi chú (gõ nội dung) trước khi tạo QR!');
            return;
        }
        qrModal.classList.remove('hidden');
        document.getElementById('qrcode').innerHTML = '';
        const url = getCleanUrl('?qr');
        new QRCode(document.getElementById('qrcode'), url);
        document.getElementById('qrUrl').textContent = url;
    }
    const btnQR = document.getElementById('btnQR');
    if (btnQR) btnQR.addEventListener('click', openQR);

    // --- FULLSCREEN MENU ---
    const fullscreenMenu = document.getElementById('fullscreenMenu');
    const btnMenuToggle = document.getElementById('btnMenuToggle');
    const btnCloseMenu = document.getElementById('btnCloseMenu');
    function closeMenu() { if (fullscreenMenu) fullscreenMenu.classList.add('hidden'); }
    if (btnMenuToggle && fullscreenMenu) {
        btnMenuToggle.addEventListener('click', () => fullscreenMenu.classList.remove('hidden'));
    }
    if (btnCloseMenu) btnCloseMenu.addEventListener('click', closeMenu);

    // Menu item handlers
    const menuMap = {
        'menuRenameSlug': () => { closeMenu(); slugInput.focus(); slugInput.select(); },
        'menuCopyLink': () => { closeMenu(); navigator.clipboard.writeText(getCleanUrl()); alert('Đã copy link!'); },
        'menuQR': () => { closeMenu(); openQR(); },
        'menuSetPassword': () => { closeMenu(); if (passwordModal) passwordModal.classList.remove('hidden'); },
        'menuDeleteNote': () => { closeMenu(); doDeleteNote(); },
        'menuDownloadTxt': () => { closeMenu(); doDownloadTxt(); },
        'menuChangePassword': () => { closeMenu(); doChangePassword(); },
        'menuRemovePassword': () => { closeMenu(); doRemovePassword(); },
        'menuSetTimer': () => { closeMenu(); doSetTimer(); }
    };
    
    const timerModal = document.getElementById('timerModal');
    function doSetTimer() {
        if (window.APP_CONFIG.isLoggedIn !== true && window.APP_CONFIG.isLoggedIn !== 'true') {
            alert('Vui lòng đăng ký tài khoản Miễn phí để sử dụng tính năng Hẹn giờ tự hủy!');
            return;
        }
        if (!currentSlug) { alert('Vui lòng tạo nội dung trước khi thiết lập hẹn giờ!'); return; }
        if (timerModal) timerModal.classList.remove('hidden');
    }

    const btnSaveTimer = document.getElementById('btnSaveTimer');
    const btnRemoveTimer = document.getElementById('btnRemoveTimer');
    const timerHours = document.getElementById('timerHours');

    if (btnSaveTimer) {
        btnSaveTimer.addEventListener('click', async () => {
            const hours = parseInt(timerHours.value);
            await submitTimer(hours);
        });
    }

    if (btnRemoveTimer) {
        btnRemoveTimer.addEventListener('click', async () => {
            await submitTimer(0);
        });
    }

    async function submitTimer(hours) {
        if (!currentSlug) return;
        try {
            const res = await fetch('api/set_timer.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ slug: currentSlug, hours: hours })
            });
            const data = await res.json();
            if (data.success) {
                alert(data.message);
                if (timerModal) timerModal.classList.add('hidden');
            } else {
                alert(data.message);
            }
        } catch (e) {
            alert('Lỗi kết nối!');
        }
    }
    Object.entries(menuMap).forEach(([id, fn]) => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('click', fn);
    });

    const btnSetPasswordInline = document.getElementById('btnSetPasswordInline');
    if (btnSetPasswordInline) {
        btnSetPasswordInline.addEventListener('click', async () => {
            if (window.APP_CONFIG.isStaticPage) return;
            
            if (!currentSlug) {
                const saveStatus = document.getElementById('saveStatus');
                if (saveStatus) saveStatus.textContent = 'Đang lưu tạm...';
                await saveNote();
            }
            
            if (!currentSlug) { alert('Vui lòng tạo nội dung trước khi đặt mật khẩu!'); return; }
            if (noteState.hasPassword) {
                doChangePassword();
            } else {
                const passwordModal = document.getElementById('passwordModal');
                if (passwordModal) passwordModal.classList.remove('hidden');
            }
        });
    }

    // --- Dynamic menu visibility ---
    function updateMenuVisibility() {
        const isLoggedIn = window.APP_CONFIG.isLoggedIn === true || window.APP_CONFIG.isLoggedIn === 'true';
        const setBtn = document.getElementById('menuSetPassword');
        const changeBtn = document.getElementById('menuChangePassword');
        const removeBtn = document.getElementById('menuRemovePassword');
        const renameBtn = document.getElementById('menuRenameSlug');
        const deleteBtn = document.getElementById('menuDeleteNote');

        if (noteState.hasPassword) {
            // Note đã có MK
            if (setBtn) setBtn.classList.add('hidden');
            if (changeBtn) changeBtn.classList.remove('hidden');
            // Xóa MK: chỉ chủ sở hữu hoặc note guest + biết MK
            if (removeBtn) {
                if (noteState.isOwner || !noteState.isOwned) removeBtn.classList.remove('hidden');
                else removeBtn.classList.add('hidden');
            }
        } else {
            // Note chưa có MK
            if (setBtn) setBtn.classList.remove('hidden');
            if (changeBtn) changeBtn.classList.add('hidden');
            if (removeBtn) removeBtn.classList.add('hidden');
        }

        // Đổi slug / Xóa: chỉ chủ sở hữu hoặc note không chủ
        if (noteState.isOwned && !noteState.isOwner) {
            if (renameBtn) renameBtn.classList.add('hidden');
            if (deleteBtn) deleteBtn.classList.add('hidden');
        } else {
            if (renameBtn) renameBtn.classList.remove('hidden');
            if (deleteBtn) deleteBtn.classList.remove('hidden');
        }

        // Cập nhật giao diện Read-Only
        const btnSave = document.getElementById('btnSave');
        const btnAddBlock = document.getElementById('btnAddNoteBlock');
        const btnAddMD = document.getElementById('btnAddMarkdownBlock');
        const btnAddQR = document.getElementById('btnAddQRBlock');
        const btnAddShortlink = document.getElementById('btnAddShortlinkBlock');
        const slugInput = document.getElementById('slugInput');
        const btnChangeSlug = document.getElementById('btnChangeSlug');
        const btnSetPasswordInline = document.getElementById('btnSetPasswordInline');
        
        if (!noteState.canEdit) {
            if (btnSave) btnSave.style.display = 'none';
            if (btnAddBlock) btnAddBlock.style.display = 'none';
            if (btnAddMD) btnAddMD.style.display = 'none';
            if (btnAddQR) btnAddQR.style.display = 'none';
            if (btnAddShortlink) btnAddShortlink.style.display = 'none';
            if (slugInput) slugInput.disabled = true;
            if (btnChangeSlug) btnChangeSlug.style.display = 'none';
            if (btnSetPasswordInline) btnSetPasswordInline.style.display = 'none';
        } else {
            if (btnSave) btnSave.style.display = '';
            if (btnAddBlock) btnAddBlock.style.display = '';
            if (btnAddMD) btnAddMD.style.display = '';
            if (btnAddQR) btnAddQR.style.display = '';
            if (btnAddShortlink) btnAddShortlink.style.display = 'flex';
            if (slugInput) slugInput.disabled = false;
            if (btnChangeSlug) btnChangeSlug.style.display = '';
            if (btnSetPasswordInline) btnSetPasswordInline.style.display = '';
        }
    }

    // --- Change Password ---
    async function doChangePassword() {
        const oldPwd = prompt('Nhập mật khẩu hiện tại:');
        if (oldPwd === null) return;
        const newPwd = prompt('Nhập mật khẩu mới:');
        if (!newPwd) { alert('Mật khẩu mới không được để trống.'); return; }
        const newHint = prompt('Gợi ý mật khẩu mới (tùy chọn, bỏ trống nếu không cần):') || '';
        try {
            const res = await fetch('api/save_note.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    slug: currentSlug,
                    action: 'change_password',
                    old_password: oldPwd,
                    new_password: newPwd,
                    new_hint: newHint
                })
            });
            const result = await res.json();
            alert(result.message);
            if (result.success) {
                window.APP_CONFIG.unlockPassword = newPwd;
                const unlocked = JSON.parse(localStorage.getItem('unlocked_notes') || '{}');
                unlocked[currentSlug] = { pwd: btoa(newPwd), exp: Date.now() + 15 * 24 * 60 * 60 * 1000 };
                localStorage.setItem('unlocked_notes', JSON.stringify(unlocked));
                loadNote(newPwd);
            }
        } catch(e) { alert('Lỗi mạng!'); }
    }

    // --- Remove Password ---
    async function doRemovePassword() {
        if (!confirm('Xóa mật khẩu khỏi note này? Bất kỳ ai cũng có thể xem.')) return;
        try {
            const res = await fetch('api/save_note.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    slug: currentSlug,
                    action: 'remove_password',
                    verify_password: window.APP_CONFIG.unlockPassword || ''
                })
            });
            const result = await res.json();
            alert(result.message);
            if (result.success) {
                noteState.hasPassword = false;
                updateMenuVisibility();
                loadNote();
            }
        } catch(e) { alert('Lỗi mạng!'); }
    }

    function autoResize(textarea) {
        if (textarea.classList.contains('collapsed')) return;
        textarea.style.height = 'auto';
        textarea.style.height = textarea.scrollHeight + 'px';
    }

    function updateStats() {
        const statsEl = document.getElementById('statsContent');
        if (!statsEl) return;
        
        const textareas = document.querySelectorAll('.editor-block');
        const totalChars = Array.from(textareas).reduce((acc, t) => acc + t.value.length, 0);
        const imagesCount = document.querySelectorAll('.image-item').length;
        
        const limits = window.APP_CONFIG.limits || { max_chars: 50000, max_images: 3 };
        
        let timeStr = '⏳ Vĩnh viễn';
        if (window.APP_CONFIG.expires_at) {
            const expStr = window.APP_CONFIG.expires_at.replace(' ', 'T');
            const exp = new Date(expStr);
            const now = new Date();
            const diffMs = exp - now;
            if (diffMs > 0) {
                const days = Math.floor(diffMs / (1000 * 60 * 60 * 24));
                const hours = Math.floor((diffMs % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                timeStr = `⏳ Còn ${days}d ${hours}h`;
            } else {
                timeStr = '⏳ Đã hết hạn';
            }
        }
        
        statsEl.textContent = `✍️ ${totalChars.toLocaleString()}/${limits.max_chars.toLocaleString()} | 🖼️ ${imagesCount}/${limits.max_images} | ${timeStr}`;
        statsEl.style.color = (totalChars > limits.max_chars) ? 'red' : '#555';
    }

    // --- PASSWORD POPUP ---
    const passwordModal = document.getElementById('passwordModal');
    if (btnSavePassword) {
        btnSavePassword.addEventListener('click', async () => {
            const pwd = passwordInput.value;
            const notePasswordHint = document.getElementById('notePasswordHint');
            const hint = notePasswordHint ? notePasswordHint.value : '';
            await saveNote(pwd, hint);
            passwordModal.classList.add('hidden');
            alert('Mật khẩu đã được lưu!');
        });
        // Handle Enter key in password/hint inputs
        [passwordInput, document.getElementById('notePasswordHint')].forEach(inp => {
            if (inp) inp.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') { e.preventDefault(); btnSavePassword.click(); }
            });
        });
    }

    // --- DELETE NOTE ---
    function doDeleteNote() {
        if (!currentSlug) { alert('Không có ghi chú để xóa.'); return; }
        if (!confirm('⚠️ Xóa toàn bộ ghi chú này (bao gồm văn bản và hình ảnh)?\n\nHÀNH ĐỘNG NÀY KHÔNG THỂ PHỤC HỒI!')) return;
        if (!confirm('Lần cuối: Bạn CHẮC CHẮN muốn xóa vĩnh viễn?')) return;
        fetch('api/delete_note.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ slug: currentSlug, verify_password: window.APP_CONFIG.unlockPassword || '' })
        }).then(r => r.json()).then(result => {
            if (result.success) { alert('Ghi chú đã bị xóa vĩnh viễn!'); window.location.href = 'index.php'; }
            else alert('Lỗi: ' + result.message);
        }).catch(() => alert('Lỗi mạng!'));
    }

    // --- DOWNLOAD .TXT ---
    function doDownloadTxt() {
        const textareas = document.querySelectorAll('.editor-block');
        let text = (titleInput ? titleInput.value + '\n\n' : '');
        textareas.forEach((t, i) => {
            if (textareas.length > 1) text += `--- Note ${i+1} ---\n`;
            text += t.value + '\n\n';
        });
        const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = (currentSlug || 'note') + '.txt';
        a.click();
    }

    // --- MULTI-BLOCK LOGIC ---
    window.IS_INITIAL_LOAD = false;
    function renderNoteBlocks(contents, blockLabels = []) {
        notesContainer.innerHTML = '';
        if (!contents || contents.length === 0) {
            contents = [''];
        }
        window.IS_INITIAL_LOAD = true;
        contents.forEach((content, index) => {
            addNoteBlock(content, index, blockLabels[index] || '');
        });
        window.IS_INITIAL_LOAD = false;
        if (btnAddNoteBlock) btnAddNoteBlock.style.display = 'block';
        const btnAddQRBlock = document.getElementById('btnAddQRBlock');
        if (btnAddQRBlock) btnAddQRBlock.style.display = 'flex';
        const btnAddShortlinkBlock = document.getElementById('btnAddShortlinkBlock');
        if (btnAddShortlinkBlock) btnAddShortlinkBlock.style.display = 'flex';
        const btnAddMarkdownBlock = document.getElementById('btnAddMarkdownBlock');
        if (btnAddMarkdownBlock) btnAddMarkdownBlock.style.display = 'block';
    }

    function escapeHTML(str) {
        if (!str) return '';
        return str.replace(/[&<>"']/g, function(m) {
            switch (m) {
                case '&': return '&amp;';
                case '<': return '&lt;';
                case '>': return '&gt;';
                case '"': return '&quot;';
                case "'": return '&#039;';
                default: return m;
            }
        });
    }

    function addNoteBlock(content = '', index = -1, blockLabel = '') {
        if (index === -1) index = notesContainer.children.length;
        
        const block = document.createElement('div');
        block.className = 'note-block';
        block.dataset.index = index;
        
        let isQR = false;
        let isMD = false;
        let isShortlink = false;
        let qrUrl = '';
        let mdContent = '';
        let shortlinkUrl = '';
        if (content.startsWith('[QR-WIDGET:')) {
            isQR = true;
            qrUrl = content.substring(11, content.length - 1);
        } else if (content.startsWith('[SHORTLINK-WIDGET:')) {
            isShortlink = true;
            shortlinkUrl = content.substring(18, content.length - 1);
        } else if (content.startsWith('[MD-WIDGET:]\n')) {
            isMD = true;
            mdContent = content.substring(13);
        }

        const defaultLabelText = `Note ${index + 1}${isQR ? ' (QR)' : (isMD ? ' (Markdown)' : (isShortlink ? ' (Short Link)' : ''))}`;
        const displayLabel = blockLabel || defaultLabelText;
        
        block.innerHTML = `
            <div class="note-actions">
                <div class="note-actions-main">
                    ${noteState.canEdit ? `<span class="drag-handle" title="Kéo để di chuyển"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M10 9h4V6h3l-5-5-5 5h3v3zm-1 1H6V7l-5 5 5 5v-3h3v-4zm14 2l-5-5v3h-3v4h3v3l5-5zm-9 3h-4v3H7l5 5 5-5h-3v-3z"/></svg></span>` : ''}
                    <span class="note-label" title="${noteState.canEdit ? 'Click để đặt tên block' : ''}">
                        <span class="note-label-text" data-custom-label="${escapeHTML(blockLabel)}" ${noteState.canEdit ? 'title="Click để đặt tên" style="cursor:pointer; border-bottom:1px dashed transparent; transition:border-color 0.2s;"' : ''}>${escapeHTML(displayLabel)}</span>
                        <input class="note-label-input" type="text" value="${escapeHTML(displayLabel)}" style="display:none;" placeholder="Tên block..." maxlength="40">
                    </span>
                </div>
                <div class="note-actions-btns">
                    ${isMD ? `<button class="btn-preview-md" title="Xem trước / Sửa">${(mdContent && mdContent.trim() !== '') ? '✏️ Edit' : '👁 Preview'}</button>` : ''}
                    ${(isMD && noteState.canEdit) ? `
                    <div class="md-dropdown-wrapper" style="position:relative; display:inline-block;">
                        <button class="btn-md-menu" title="Tùy chọn .md" style="padding: 4px 8px; font-size: 11px; background: rgba(0,0,0,0.05); border: 1px solid rgba(0,0,0,0.1); border-radius: 4px; color: inherit; cursor: pointer; display: flex; align-items: center; gap: 4px;">📂 .md <span style="font-size:8px;">▼</span></button>
                        <div class="md-dropdown-content" style="display:none; position:absolute; top:100%; left:50%; transform:translateX(-50%); margin-top:5px; background:var(--glass-bg); border:1px solid var(--glass-border); border-radius:6px; box-shadow:0 4px 15px rgba(0,0,0,0.1); padding:4px; z-index:1000; min-width:80px; backdrop-filter: blur(10px);">
                            <button class="btn-import-md" style="display:block; width:100%; text-align:left; padding:6px 10px; border:none; background:transparent; font-size:12px; cursor:pointer; border-radius:4px; color:inherit;">⬆️ Import</button>
                            <button class="btn-download-md" style="display:block; width:100%; text-align:left; padding:6px 10px; border:none; background:transparent; font-size:12px; cursor:pointer; border-radius:4px; color:inherit; margin-top:2px;">⬇️ Export</button>
                        </div>
                    </div>
                    ` : (isMD ? '<button class="btn-download-md" title="Tải xuống file .md">⬇️ .md</button>' : '')}
                    <button class="btn-collapse-block" title="Thu gọn/Mở rộng">🔽 Thu gọn</button>
                    <button class="btn-copy-block" title="Copy">📄 Copy</button>
                    ${(!isQR && !isShortlink && noteState.canEdit) ? '<button class="btn-paste-block" title="Paste">📋 Paste</button>' : ''}
                    ${noteState.canEdit ? '<button class="btn-delete-block" title="Xóa">🗑️</button>' : ''}
                </div>
            </div>
            ${isQR ? `
            <div class="qr-widget-container" style="padding: 15px; border: 1px dashed var(--glass-border); border-radius: 8px; background: rgba(0,0,0,0.02); margin-top: 5px;">
                <div class="qr-widget-body" style="display: ${window.IS_INITIAL_LOAD ? 'none' : 'block'};">
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; align-items: flex-start;">
                        <textarea class="qr-input" placeholder="Nhập link hoặc đoạn văn bản (hỗ trợ xuống dòng) cần tạo QR" style="flex: 1; min-width: 200px; padding: 10px; border: 1px solid var(--glass-border); border-radius: 6px; resize: vertical; min-height: 44px; font-family: inherit; line-height: 1.5; background: var(--glass-bg); color: var(--text-main);" ${!noteState.canEdit ? 'readonly' : ''}>${escapeHTML(qrUrl)}</textarea>
                        ${noteState.canEdit ? '<button class="btn btn-primary btn-generate-qr" style="white-space: nowrap; height: 44px;">Tạo / Tải QR</button>' : ''}
                    </div>
                    <div class="qr-preview" style="margin-top: 15px; text-align: center; display: ${qrUrl ? 'block' : 'none'};">
                        <div class="qr-canvas-container" style="display: inline-block; padding: 10px; background: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);"></div>
                        <div style="margin-top: 10px;">
                            <button class="btn btn-outline btn-download-qr">⬇️ Tải PNG</button>
                        </div>
                    </div>
                </div>
            </div>
            <textarea class="editor-block" style="display:none;" ${!noteState.canEdit ? 'readonly' : ''}>${escapeHTML(content)}</textarea>
            ` : (isShortlink ? `
            <div class="shortlink-widget-container" style="padding: 15px; border: 1px dashed var(--glass-border); border-radius: 8px; background: rgba(0,0,0,0.02); margin-top: 5px;">
                <div class="shortlink-widget-body" style="display: ${window.IS_INITIAL_LOAD ? 'none' : 'block'};">
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; align-items: flex-start;">
                        <input type="url" class="shortlink-input" placeholder="Nhập URL dài (VD: https://google.com)" style="flex: 1; min-width: 200px; padding: 10px; border: 1px solid var(--glass-border); border-radius: 6px; background: var(--glass-bg); color: var(--text-main);" value="${escapeHTML(shortlinkUrl)}" ${!noteState.canEdit ? 'readonly' : ''}>
                        ${noteState.canEdit ? '<button class="btn btn-primary btn-generate-shortlink" style="white-space: nowrap; height: 44px;">Tạo Link Rút Gọn</button>' : ''}
                    </div>
                    ${noteState.canEdit && !shortlinkUrl ? `
                    <div class="shortlink-seo-fields" style="display: flex; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--glass-border);">
                        <label style="font-size: 0.85rem; font-weight: 600; color: var(--text-muted);">Cấu hình hiển thị mạng xã hội (Facebook, Zalo...)</label>
                        <input type="text" class="shortlink-seo-title" placeholder="Tiêu đề hiển thị (Tùy chọn)" style="padding: 8px; border-radius: 4px; border: 1px solid var(--glass-border);">
                        <input type="url" class="shortlink-seo-image" placeholder="Link ảnh minh họa (Tùy chọn)" style="padding: 8px; border-radius: 4px; border: 1px solid var(--glass-border);">
                    </div>
                    ` : ''}
                    <div class="shortlink-preview" style="margin-top: 15px; text-align: center; display: ${shortlinkUrl ? 'block' : 'none'};">
                        <p style="margin-bottom: 10px;">Link rút gọn của bạn:</p>
                        <a href="${escapeHTML(shortlinkUrl)}" target="_blank" class="shortlink-result" style="font-weight: bold; color: var(--primary); font-size: 1.1rem; word-break: break-all;">${escapeHTML(shortlinkUrl)}</a>
                        <div style="margin-top: 10px; display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <button class="btn btn-outline btn-copy-shortlink">📋 Copy Link</button>
                            <button class="btn btn-outline btn-qr-shortlink">🔲 Mã QR</button>
                        </div>
                        <div class="shortlink-qr-display" style="display: none; margin-top: 15px; padding-top: 15px; border-top: 1px dashed var(--glass-border);">
                            <div class="shortlink-qr-canvas" style="display: flex; justify-content: center;"></div>
                            <button class="btn btn-outline btn-download-shortlink-qr" style="margin-top: 10px; font-size: 0.85rem;">⬇️ Tải ảnh QR Code</button>
                        </div>
                    </div>
                </div>
            </div>
            <textarea class="editor-block" style="display:none;" ${!noteState.canEdit ? 'readonly' : ''}>${escapeHTML(content)}</textarea>
            ` : (isMD ? `
            <div class="md-widget-container" style="position: relative; margin-top: 5px;">
                <textarea class="editor-block md-input" data-type="markdown" placeholder="Nhập mã Markdown vào đây..." style="display: ${(mdContent && mdContent.trim() !== '') ? 'none' : 'block'}; border-radius: 8px; font-family: monospace;" ${!noteState.canEdit ? 'readonly' : ''}></textarea>
                <div class="markdown-preview" style="display: ${(mdContent && mdContent.trim() !== '') ? 'block' : 'none'}; border: 1px solid var(--glass-border); border-radius: 8px; min-height: 100px; background: rgba(0,0,0,0.01);"></div>
            </div>
            ` : `
            <textarea class="editor-block" placeholder="${escapeHTML((window.APP_CONFIG && window.APP_CONFIG.editorPlaceholder) || 'Bắt đầu gõ nội dung hoặc paste hình ảnh vào đây...')}" ${!noteState.canEdit ? 'readonly' : ''}></textarea>
            `))}
        `;
        
        const textarea = block.querySelector('.editor-block');
        if (!isQR && !isMD && !isShortlink) textarea.value = content;
        if (isMD) textarea.value = mdContent;

        // --- BLOCK LABEL RENAME (click to edit) ---
        if (noteState.canEdit) {
            const labelText = block.querySelector('.note-label-text');
            const labelInput = block.querySelector('.note-label-input');
            if (labelText && labelInput) {
                const startEditing = () => {
                    labelInput.value = labelText.dataset.customLabel || labelText.textContent;
                    labelText.style.display = 'none';
                    labelInput.style.display = 'inline-block';
                    labelInput.focus();
                    labelInput.select();
                };
                const finishEditing = () => {
                    const val = labelInput.value.trim();
                    const defaultLabel = `Note ${index + 1}${isQR ? ' (QR)' : (isMD ? ' (Markdown)' : '')}`;
                    labelText.dataset.customLabel = val;
                    labelText.textContent = val || defaultLabel;
                    labelInput.style.display = 'none';
                    labelText.style.display = 'inline';
                    clearTimeout(saveTimeout);
                    saveTimeout = setTimeout(saveNote, 1000);
                };
                labelText.addEventListener('click', startEditing);
                labelText.addEventListener('mouseenter', () => { labelText.style.borderBottomColor = 'var(--primary)'; });
                labelText.addEventListener('mouseleave', () => { labelText.style.borderBottomColor = 'transparent'; });
                labelInput.addEventListener('blur', finishEditing);
                labelInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') { e.preventDefault(); labelInput.blur(); }
                    if (e.key === 'Escape') {
                        labelInput.value = labelText.dataset.customLabel || '';
                        labelInput.blur();
                    }
                });
            }
        }
        
        if (isQR) {
            const qrInput = block.querySelector('.qr-input');
            const btnGen = block.querySelector('.btn-generate-qr');
            const qrPreview = block.querySelector('.qr-preview');
            const canvasContainer = block.querySelector('.qr-canvas-container');
            const btnDownload = block.querySelector('.btn-download-qr');

            const toUtf8 = (str) => {
                let out = "", i, len = str.length, c;
                for(i = 0; i < len; i++) {
                    c = str.charCodeAt(i);
                    if ((c >= 0x0001) && (c <= 0x007F)) {
                        out += str.charAt(i);
                    } else if (c > 0x07FF) {
                        out += String.fromCharCode(0xE0 | ((c >> 12) & 0x0F));
                        out += String.fromCharCode(0x80 | ((c >>  6) & 0x3F));
                        out += String.fromCharCode(0x80 | ((c >>  0) & 0x3F));
                    } else {
                        out += String.fromCharCode(0xC0 | ((c >>  6) & 0x1F));
                        out += String.fromCharCode(0x80 | ((c >>  0) & 0x3F));
                    }
                }
                return out;
            };

            const generateQR = (autoShow = true) => {
                const val = qrInput.value.trim();
                if (!val) { alert('Vui lòng nhập nội dung'); return; }
                canvasContainer.innerHTML = '';
                
                try {
                    new QRCode(canvasContainer, { 
                        text: toUtf8(val), 
                        width: 700, 
                        height: 700,
                        correctLevel: QRCode.CorrectLevel.H
                    });
                    
                    // Thu nhỏ hiển thị trên màn hình
                    const canvas = canvasContainer.querySelector('canvas');
                    if (canvas) { canvas.style.width = '250px'; canvas.style.height = '250px'; }
                    const img = canvasContainer.querySelector('img');
                    if (img) { img.style.width = '250px'; img.style.height = '250px'; }

                    if (autoShow) {
                        qrPreview.style.display = 'block';
                        const btnCollapse = block.querySelector('.btn-collapse-block');
                        if (btnCollapse) btnCollapse.innerHTML = '🔽 Thu gọn';
                    }
                    textarea.value = `[QR-WIDGET:${val}]`;
                    
                    clearTimeout(saveTimeout);
                    saveStatus.textContent = 'Đang soạn...';
                    saveTimeout = setTimeout(saveNote, 1000);
                } catch (e) {
                    alert('Lỗi tạo QR: Văn bản quá dài hoặc chứa ký tự không được hỗ trợ.');
                }
            };

            if (btnGen) {
                btnGen.addEventListener('click', generateQR);
            }
            if (qrInput && noteState.canEdit) {
                qrInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') generateQR();
                });
            }

            btnDownload.addEventListener('click', () => {
                const domainName = window.location.hostname.replace('www.', '');
                const slugStr = currentSlug ? `-${currentSlug}` : '';
                const downloadName = `${domainName}${slugStr}.png`;
                
                const canvas = canvasContainer.querySelector('canvas');
                if (canvas) {
                    const a = document.createElement('a');
                    a.href = canvas.toDataURL("image/png");
                    a.download = downloadName;
                    a.click();
                } else {
                    const img = canvasContainer.querySelector('img');
                    if (img && img.src) {
                        const a = document.createElement('a');
                        a.href = img.src;
                        a.download = downloadName;
                        a.click();
                    }
                }
            });

            qrInput.addEventListener('click', () => {
                if (qrPreview.style.display === 'none') {
                    qrPreview.style.display = 'block';
                }
            });

            if (qrUrl) {
                setTimeout(() => {
                    generateQR(false);
                }, 100);
            }
        }

        if (isShortlink) {
            const shortlinkInput = block.querySelector('.shortlink-input');
            const btnGen = block.querySelector('.btn-generate-shortlink');
            const preview = block.querySelector('.shortlink-preview');
            const resultLink = block.querySelector('.shortlink-result');
            const btnCopySL = block.querySelector('.btn-copy-shortlink');
            const btnQrSL = block.querySelector('.btn-qr-shortlink');
            const qrDisplay = block.querySelector('.shortlink-qr-display');
            const qrCanvasSL = block.querySelector('.shortlink-qr-canvas');
            const btnDownloadQrSL = block.querySelector('.btn-download-shortlink-qr');
            
            if (btnQrSL) {
                btnQrSL.addEventListener('click', () => {
                    const url = resultLink.href;
                    if (!url || url === window.location.href) {
                        alert('Vui lòng tạo link rút gọn trước.');
                        return;
                    }
                    if (qrDisplay.style.display === 'block') {
                        qrDisplay.style.display = 'none';
                        return;
                    }
                    qrDisplay.style.display = 'block';
                    qrCanvasSL.innerHTML = '';
                    try {
                        const toUtf8 = (str) => {
                            let out = "", i, len = str.length, c;
                            for(i = 0; i < len; i++) {
                                c = str.charCodeAt(i);
                                if ((c >= 0x0001) && (c <= 0x007F)) { out += str.charAt(i); }
                                else if (c > 0x07FF) { out += String.fromCharCode(0xE0 | ((c >> 12) & 0x0F), 0x80 | ((c >>  6) & 0x3F), 0x80 | ((c >>  0) & 0x3F)); }
                                else { out += String.fromCharCode(0xC0 | ((c >>  6) & 0x1F), 0x80 | ((c >>  0) & 0x3F)); }
                            }
                            return out;
                        };
                        new QRCode(qrCanvasSL, { 
                            text: toUtf8(url), 
                            width: 200, 
                            height: 200,
                            correctLevel: QRCode.CorrectLevel.H
                        });
                    } catch (e) {
                        alert('Lỗi tạo QR Code.');
                    }
                });
                
                btnDownloadQrSL.addEventListener('click', () => {
                    const domainName = window.location.hostname.replace('www.', '');
                    const canvas = qrCanvasSL.querySelector('canvas');
                    if (!canvas) return;
                    const link = document.createElement('a');
                    link.download = `QR_${domainName}.png`;
                    link.href = canvas.toDataURL("image/png");
                    link.click();
                });
            }

            const generateShortlink = async (autoShow = true) => {
                const val = shortlinkInput.value.trim();
                if (!val) { alert('Vui lòng nhập URL dài'); return; }
                
                if (autoShow) {
                    saveStatus.textContent = 'Đang tạo link...';
                }
                
                try {
                    const seoTitle = block.querySelector('.shortlink-seo-title')?.value || '';
                    const seoImage = block.querySelector('.shortlink-seo-image')?.value || '';
                    
                    const res = await fetch('api/shorten.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            original_url: val,
                            seo_title: seoTitle,
                            seo_image: seoImage,
                            csrf_token: window.APP_CONFIG?.csrfToken || ''
                        })
                    });
                    const data = await res.json();
                    if (data.success) {
                        const newUrl = data.short_url;
                        resultLink.href = newUrl;
                        resultLink.textContent = newUrl;
                        
                        if (autoShow) {
                            preview.style.display = 'block';
                            textarea.value = `[SHORTLINK-WIDGET:${newUrl}]`;
                            const btnCollapse = block.querySelector('.btn-collapse-block');
                            if (btnCollapse) btnCollapse.innerHTML = '🔽 Thu gọn';
                            
                            clearTimeout(saveTimeout);
                            saveStatus.textContent = 'Đang lưu...';
                            saveTimeout = setTimeout(saveNote, 1000);
                        }
                    } else {
                        if (autoShow) alert(data.message || 'Lỗi khi tạo link rút gọn');
                    }
                } catch(e) {
                    if (autoShow) alert('Lỗi mạng khi tạo link rút gọn');
                }
            };

            if (btnGen) {
                btnGen.addEventListener('click', () => generateShortlink(true));
            }
            
            if (shortlinkInput && noteState.canEdit) {
                shortlinkInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') generateShortlink(true);
                });
            }

            if (btnCopySL) {
                btnCopySL.addEventListener('click', () => {
                    navigator.clipboard.writeText(resultLink.href).then(() => {
                        const orig = btnCopySL.innerHTML;
                        btnCopySL.innerHTML = '✅ OK';
                        setTimeout(() => btnCopySL.innerHTML = orig, 2000);
                    });
                });
            }
            
            shortlinkInput.addEventListener('click', () => {
                if (preview.style.display === 'none' && resultLink.href && resultLink.href !== window.location.href) {
                    preview.style.display = 'block';
                    const btnCollapse = block.querySelector('.btn-collapse-block');
                    if (btnCollapse) btnCollapse.innerHTML = '🔽 Thu gọn';
                }
            });

            if (shortlinkUrl) {
                // Do nothing on load for preview display, just let widget-body display handle it.
            }
        }

        if (isMD) {
            const mdInput = block.querySelector('.md-input');
            const mdPreview = block.querySelector('.markdown-preview');
            const btnPreview = block.querySelector('.btn-preview-md');
            const btnImportMd = block.querySelector('.btn-import-md');
            const btnDownloadMd = block.querySelector('.btn-download-md');
            
            const updatePreview = () => {
                if (window.marked) {
                    mdPreview.innerHTML = marked.parse(mdInput.value);
                }
            };
            updatePreview();

            if (btnPreview) {
                let isPreviewing = (mdContent && mdContent.trim() !== '');
                btnPreview.addEventListener('click', () => {
                    isPreviewing = !isPreviewing;
                    if (isPreviewing) {
                        updatePreview();
                        mdInput.style.display = 'none';
                        mdPreview.style.display = 'block';
                        btnPreview.innerHTML = '✏️ Edit';
                    } else {
                        mdInput.style.display = 'block';
                        mdPreview.style.display = 'none';
                        btnPreview.innerHTML = '👁 Preview';
                    }
                });
            }

            // --- MD MENU TOGGLE ---
            const btnMdMenu = block.querySelector('.btn-md-menu');
            const mdDropdownContent = block.querySelector('.md-dropdown-content');
            if(btnMdMenu && mdDropdownContent) {
                btnMdMenu.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const isShowing = mdDropdownContent.style.display === 'block';
                    document.querySelectorAll('.md-dropdown-content').forEach(el => el.style.display = 'none');
                    if(!isShowing) mdDropdownContent.style.display = 'block';
                });
            }

            // --- IMPORT .MD ---
            if (btnImportMd) {
                btnImportMd.addEventListener('click', () => {
                    const fileInput = document.createElement('input');
                    fileInput.type = 'file';
                    fileInput.accept = '.md,.txt';
                    fileInput.onchange = e => {
                        const file = e.target.files[0];
                        if (!file) return;
                        const reader = new FileReader();
                        reader.onload = function(evt) {
                            mdInput.value = evt.target.result;
                            updatePreview();
                            
                            // Nếu đang ở Edit mode, tự động chuyển sang Preview mode để xem ngay
                            if (btnPreview && btnPreview.innerHTML.includes('Preview')) {
                                btnPreview.click();
                            }
                            
                            // Trigger tự động lưu
                            clearTimeout(saveTimeout);
                            saveStatus.textContent = 'Đang soạn...';
                            saveTimeout = setTimeout(saveNote, 1000);
                        };
                        reader.readAsText(file);
                    };
                    fileInput.click();
                });
            }

            // --- DOWNLOAD .MD ---
            if (btnDownloadMd) {
                btnDownloadMd.addEventListener('click', () => {
                    const labelEl = block.querySelector('.note-label-text');
                    const customLabel = labelEl ? labelEl.dataset.customLabel : '';
                    const defaultName = `note-${index + 1}`;
                    // Dùng tên block làm tên file, làm sạch ký tự không hợp lệ
                    const rawName = customLabel || defaultName;
                    const safeName = rawName.replace(/[\\/:*?"<>|]/g, '-').trim() || defaultName;
                    const blob = new Blob([mdInput.value], { type: 'text/markdown;charset=utf-8' });
                    const a = document.createElement('a');
                    a.href = URL.createObjectURL(blob);
                    a.download = safeName + '.md';
                    a.click();
                    URL.revokeObjectURL(a.href);
                });
            }

            mdInput.addEventListener('input', () => {
                clearTimeout(saveTimeout);
                saveStatus.textContent = 'Đang soạn...';
                saveTimeout = setTimeout(saveNote, 2000);
            });
        }
        
        const btnCollapse = block.querySelector('.btn-collapse-block');
        if (btnCollapse) {
            if (isQR || isShortlink) {
                if (window.IS_INITIAL_LOAD) {
                    btnCollapse.innerHTML = '🔼 Mở rộng';
                } else {
                    btnCollapse.innerHTML = '🔽 Thu gọn';
                }
            }
            btnCollapse.addEventListener('click', () => {
                if (isQR) {
                    const body = block.querySelector('.qr-widget-body');
                    if (body.style.display === 'none') {
                        body.style.display = 'block';
                        btnCollapse.innerHTML = '🔽 Thu gọn';
                    } else {
                        body.style.display = 'none';
                        btnCollapse.innerHTML = '🔼 Mở rộng';
                    }
                } else if (isShortlink) {
                    const body = block.querySelector('.shortlink-widget-body');
                    if (body.style.display === 'none') {
                        body.style.display = 'block';
                        btnCollapse.innerHTML = '🔽 Thu gọn';
                    } else {
                        body.style.display = 'none';
                        btnCollapse.innerHTML = '🔼 Mở rộng';
                    }
                } else {
                    textarea.classList.toggle('collapsed');
                    if (textarea.classList.contains('collapsed')) {
                        btnCollapse.innerHTML = '🔼 Mở rộng';
                        textarea.style.height = ''; 
                    } else {
                        btnCollapse.innerHTML = '🔽 Thu gọn';
                        autoResize(textarea);
                    }
                }
            });
        }

        if (!isQR) {
            textarea.addEventListener('click', () => {
                if (textarea.classList.contains('collapsed')) {
                    btnCollapse.click();
                }
            });
            
            textarea.addEventListener('input', () => {
                autoResize(textarea);
                updateStats();
                clearTimeout(saveTimeout);
                saveStatus.textContent = 'Đang soạn...';
                saveTimeout = setTimeout(saveNote, 2000);
            });

            if (content && content.trim().length > 0) {
                textarea.classList.add('collapsed');
                btnCollapse.innerHTML = '🔼 Mở rộng';
            } else {
                setTimeout(() => autoResize(textarea), 10);
            }

            textarea.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && e.ctrlKey) {
                    clearTimeout(saveTimeout);
                    saveNote();
                }
            });
            
            textarea.addEventListener('paste', async (e) => {
                const items = (e.clipboardData || e.originalEvent.clipboardData).items;
                for (const item of items) {
                    if (item.type.indexOf('image') === 0) {
                        e.preventDefault();
                        if (!currentSlug) await saveNote();
                        const file = item.getAsFile();
                        resizeAndUploadImage(file);
                    }
                }
            });
        }

        const btnCopy = block.querySelector('.btn-copy-block');
        btnCopy.addEventListener('click', () => {
            let textToCopy = isQR ? block.querySelector('.qr-input').value : (isShortlink ? block.querySelector('.shortlink-input').value : textarea.value);
            navigator.clipboard.writeText(textToCopy).then(() => {
                const orig = btnCopy.innerHTML;
                btnCopy.innerHTML = '✅ OK';
                setTimeout(() => btnCopy.innerHTML = orig, 2000);
            }).catch(() => {
                if (!isQR && !isShortlink) {
                    textarea.select();
                    document.execCommand('copy');
                    alert('Đã copy nội dung vùng này!');
                } else {
                    alert('Lỗi khi copy');
                }
            });
        });

        const btnPaste = block.querySelector('.btn-paste-block');
        if (btnPaste) {
            btnPaste.addEventListener('click', async () => {
                try {
                    const text = await navigator.clipboard.readText();
                    const start = textarea.selectionStart;
                    const end = textarea.selectionEnd;
                    textarea.value = textarea.value.substring(0, start) + text + textarea.value.substring(end);
                    textarea.selectionStart = textarea.selectionEnd = start + text.length;
                    textarea.focus();
                    
                    clearTimeout(saveTimeout);
                    saveStatus.textContent = 'Đang soạn...';
                    saveTimeout = setTimeout(saveNote, 2000);
                } catch (err) {
                    alert('Trình duyệt chặn dán trực tiếp. Vui lòng nhấn giữ vào vùng soạn thảo và chọn "Dán" (Paste).');
                }
            });
        }

        const btnDelete = block.querySelector('.btn-delete-block');
        if (btnDelete) {
            btnDelete.addEventListener('click', () => {
                const totalBlocks = document.querySelectorAll('.note-block').length;
                if (totalBlocks <= 1) {
                    alert('Phải có ít nhất 1 vùng note!');
                    return;
                }
                if (confirm('Xóa note này?')) {
                    block.remove();
                    updateBlockLabels();
                    updateStats();
                    saveNote();
                }
            });
        }
        
        notesContainer.appendChild(block);
        if (index === 0) updateStats();
    }
    
    function updateBlockLabels() {
        const blocks = notesContainer.querySelectorAll('.note-block');
        blocks.forEach((block, idx) => {
            block.dataset.index = idx;
            const label = block.querySelector('.note-label');
            if (label && label.childNodes.length > 0) {
                 label.childNodes[0].nodeValue = `Note ${idx + 1} `;
            }
        });
    }

    if (titleInput) {
        let originalText = titleInput.value;
        if (!noteState.canEdit) {
            titleInput.readOnly = true;
        } else {
            titleInput.readOnly = false;
        }
        titleInput.addEventListener('input', () => {
            clearTimeout(saveTimeout);
            saveStatus.textContent = 'Đang soạn...';
            saveTimeout = setTimeout(saveNote, 2000);
        });
    }

    if (btnAddNoteBlock) {
        btnAddNoteBlock.addEventListener('click', () => {
            addNoteBlock('');
            saveNote();
        });
    }

    const btnAddQRBlock = document.getElementById('btnAddQRBlock');
    if (btnAddQRBlock) {
        btnAddQRBlock.addEventListener('click', () => {
            addNoteBlock('[QR-WIDGET:]');
            saveNote();
        });
    }

    const btnAddShortlinkBlock = document.getElementById('btnAddShortlinkBlock');
    if (btnAddShortlinkBlock) {
        btnAddShortlinkBlock.addEventListener('click', () => {
            addNoteBlock('[SHORTLINK-WIDGET:]');
            saveNote();
        });
    }

    const btnAddMarkdownBlock = document.getElementById('btnAddMarkdownBlock');
    if (btnAddMarkdownBlock) {
        btnAddMarkdownBlock.addEventListener('click', () => {
            addNoteBlock('[MD-WIDGET:]\n');
            saveNote();
        });
    }

    function resizeAndUploadImage(file) {
        const reader = new FileReader();
        reader.onload = (event) => {
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                const MAX_WIDTH = 1200;
                let width = img.width;
                let height = img.height;

                if (width > MAX_WIDTH) {
                    height *= MAX_WIDTH / width;
                    width = MAX_WIDTH;
                }
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);
                
                canvas.toBlob((blob) => {
                    uploadImage(blob, file.name || 'image.jpg');
                }, 'image/jpeg', 0.85); // Compress
            };
            img.src = event.target.result;
        };
        reader.readAsDataURL(file);
    }

    async function uploadImage(blob, filename) {
        saveStatus.textContent = 'Đang khởi tạo ảnh...';
        // Ép lưu ghi chú trước để đảm bảo Note đã tồn tại trong Database
        await saveNote();

        saveStatus.textContent = 'Đang tải ảnh lên...';
        const formData = new FormData();
        formData.append('image', blob, filename);
        formData.append('slug', currentSlug);

        try {
            const res = await fetch('api/upload_image.php', {
                method: 'POST',
                body: formData
            });
            const result = await res.json();
            
            if (result.success) {
                saveStatus.textContent = 'Ảnh đã tải lên ✓';
                loadNote(); // reload images
            } else {
                saveStatus.textContent = 'Lỗi upload';
                alert(result.message);
            }
        } catch (e) {
            saveStatus.textContent = 'Lỗi mạng khi up ảnh!';
        }
    }

    function renderImages(images) {
        imageGallery.innerHTML = '';
        if(images && images.length > 0) {
            images.forEach(img => {
                const div = document.createElement('div');
                div.className = 'image-item';
                const a = document.createElement('a');
                a.href = img.file_path;
                a.target = '_blank';
                const imgEl = document.createElement('img');
                imgEl.src = img.file_path;
                imgEl.alt = 'Note image';
                a.appendChild(imgEl);
                div.appendChild(a);

                const delBtn = document.createElement('button');
                delBtn.className = 'btn-delete-img';
                delBtn.innerHTML = '×';
                delBtn.title = 'Xóa ảnh';
                delBtn.onclick = async (e) => {
                    e.preventDefault();
                    if (!confirm('Bạn có chắc chắn muốn xóa ảnh này? Hành động này không thể hoàn tác.')) return;
                    
                    try {
                        const res = await fetch('api/delete_image.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                image_id: img.id,
                                verify_password: window.APP_CONFIG.unlockPassword || ''
                            })
                        });
                        const data = await res.json();
                        if (data.success) {
                            div.remove();
                            loadNote(window.APP_CONFIG.unlockPassword || ''); // Reload to sync stats & state
                        } else {
                            alert(data.message || 'Lỗi khi xóa ảnh');
                        }
                    } catch (err) {
                        alert('Lỗi mạng khi xóa ảnh!');
                    }
                };
                div.appendChild(delBtn);

                imageGallery.appendChild(div);
            });
        }
        updateStats();
    }

    if (typeof Sortable !== 'undefined' && notesContainer) {
        new Sortable(notesContainer, {
            handle: '.drag-handle',
            animation: 150,
            onEnd: function () {
                updateBlockLabels();
                saveNote();
            }
        });
    }
});
// Global click listener to close MD dropdowns
document.addEventListener('click', () => {
    document.querySelectorAll('.md-dropdown-content').forEach(el => el.style.display = 'none');
});
