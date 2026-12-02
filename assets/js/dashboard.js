/**
 * SkyHS Dashboard JavaScript
 * All frontend dashboard functionality. Unified and deduplicated.
 */
(function() {
    'use strict';

    // Load localized config from skyhshosoDashboard or fallback to global globals
    var config = {
        ajaxUrl: typeof skyhshosoDashboard !== 'undefined' && skyhshosoDashboard.ajaxUrl ? skyhshosoDashboard.ajaxUrl : (typeof ajaxurl !== 'undefined' ? ajaxurl : '/wp-admin/admin-ajax.php'),
        collaboratorNonce: typeof skyhshosoDashboard !== 'undefined' && skyhshosoDashboard.collaboratorNonce ? skyhshosoDashboard.collaboratorNonce : '',
        dashboardNonce: typeof skyhshosoDashboard !== 'undefined' && skyhshosoDashboard.nonce ? skyhshosoDashboard.nonce : '',
        switchNonce: typeof skyhshosoDashboard !== 'undefined' && skyhshosoDashboard.switchNonce ? skyhshosoDashboard.switchNonce : '',
        i18n: typeof skyhshosoDashboard !== 'undefined' && skyhshosoDashboard.i18n ? skyhshosoDashboard.i18n : {}
    };

    /**
     * 1. Account Redirect Handler
     */
    function initRedirect() {
        var redirectEl = document.getElementById('skyhshoso-redirect-url');
        if (redirectEl && redirectEl.dataset.url) {
            window.location.href = redirectEl.dataset.url;
        }
    }

    /**
     * 2. Initialize general search inputs with clear triggers
     */
    function initSearchInputs() {
        var searchInputs = document.querySelectorAll('.skyhshoso-search-input');
        searchInputs.forEach(function(input) {
            var clearBtn = input.parentElement.querySelector('.skyhshoso-search-clear');
            if (!clearBtn) return;

            input.setAttribute('data-value', input.value);
            input.addEventListener('input', function() {
                this.setAttribute('data-value', this.value);
            });

            clearBtn.addEventListener('click', function() {
                input.value = '';
                input.setAttribute('data-value', '');
                input.focus();
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });
    }

    /**
     * 3. Server-side Paginated Search/Filter System (AJAX-based)
     */
    function setupPagination(cfg) {
        var container = document.getElementById(cfg.paginationContainerId);
        var tbody = cfg.tbodyId ? document.getElementById(cfg.tbodyId) : null;
        var input = document.getElementById(cfg.searchInputId);
        var noResults = document.getElementById(cfg.noResultsId);
        var table = cfg.tableId ? document.getElementById(cfg.tableId) : null;

        if (!container || !tbody) return;

        var totalPages = parseInt(container.getAttribute('data-total-pages')) || 1;
        var currentPage = parseInt(container.getAttribute('data-current-page')) || 1;
        var searchTerm = '';
        var ajaxAction = cfg.ajaxAction;
        var debounceTimer;

        function fetchPage(page, search, callback) {
            var baseUrl = container.getAttribute('data-base-url') || '';
            var fd = new FormData();
            fd.append('action', ajaxAction);
            fd.append('paged', page);
            fd.append('search', search);
            fd.append('nonce', config.dashboardNonce);
            fd.append('base_url', baseUrl);

            fetch(config.ajaxUrl, {
                method: 'POST',
                body: new URLSearchParams(fd)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    tbody.innerHTML = d.data.html;
                    currentPage = d.data.current_page;
                    totalPages = d.data.total_pages;
                    renderControls();
                    if (noResults) {
                        var hasRows = tbody.querySelectorAll('tr').length > 0;
                        noResults.style.display = hasRows ? 'none' : 'block';
                    }
                    if (table) {
                        table.style.display = tbody.querySelectorAll('tr').length > 0 ? 'table' : 'none';
                    }
                    if (callback) callback(d.data);
                }
            })
            .catch(function() {
                // Silently fail — keep existing content
            });
        }

        function renderControls() {
            container.innerHTML = '';
            if (totalPages <= 1) return;

            var prevBtn = document.createElement('button');
            prevBtn.className = 'skyhshoso-pagination-btn';
            prevBtn.innerHTML = '&laquo;';
            prevBtn.disabled = currentPage === 1;
            prevBtn.addEventListener('click', function() {
                if (currentPage > 1) {
                    fetchPage(currentPage - 1, searchTerm);
                }
            });
            container.appendChild(prevBtn);

            for (var i = 1; i <= totalPages; i++) {
                (function(pageNum) {
                    var pageBtn = document.createElement('button');
                    pageBtn.className = 'skyhshoso-pagination-btn';
                    if (pageNum === currentPage) {
                        pageBtn.classList.add('active');
                    }
                    pageBtn.innerText = pageNum;
                    pageBtn.addEventListener('click', function() {
                        if (pageNum !== currentPage) {
                            fetchPage(pageNum, searchTerm);
                        }
                    });
                    container.appendChild(pageBtn);
                })(i);
            }

            var nextBtn = document.createElement('button');
            nextBtn.className = 'skyhshoso-pagination-btn';
            nextBtn.innerHTML = '&raquo;';
            nextBtn.disabled = currentPage === totalPages;
            nextBtn.addEventListener('click', function() {
                if (currentPage < totalPages) {
                    fetchPage(currentPage + 1, searchTerm);
                }
            });
            container.appendChild(nextBtn);
        }

        if (input) {
            input.addEventListener('input', function() {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(function() {
                    searchTerm = input.value.trim();
                    fetchPage(1, searchTerm);
                }, 300);
            });
        }

        renderControls();
    }

    /**
     * 5. Pricing & Period Toggle Sliders
     */
    function initPeriodToggle() {
        var toggles = document.querySelectorAll('.skyhshoso-material-toggle-input');
        var slider = document.querySelector('.skyhshoso-material-toggle-slider');
        var cards = document.querySelectorAll('.skyhshoso-period-card');

        function sync(inp) {
            if (!slider || !inp) return;
            var label = inp.nextElementSibling;
            slider.style.width = label.offsetWidth + 'px';
            slider.style.transform = 'translateX(' + inp.parentElement.offsetLeft + 'px)';
        }

        toggles.forEach(function(inp) {
            inp.addEventListener('change', function() {
                sync(this);
                var grp = this.getAttribute('data-period-group');
                cards.forEach(function(c) {
                    c.style.display = c.getAttribute('data-period-group') === grp ? 'block' : 'none';
                });
            });
        });

        // Init state
        var initChecked = document.querySelector('.skyhshoso-material-toggle-input:checked');
        if (initChecked) {
            sync(initChecked);
            var grp = initChecked.getAttribute('data-period-group');
            cards.forEach(function(c) {
                c.style.display = c.getAttribute('data-period-group') === grp ? 'block' : 'none';
            });
        }

        window.addEventListener('resize', function() {
            var active = document.querySelector('.skyhshoso-material-toggle-input:checked');
            if (active) sync(active);
        });
    }

    /**
     * 6. Add Domain Form Controller (Unified Single Handler)
     */
    function initAddDomainForm() {
        var form = document.getElementById('skyhshoso-add-domain-form');
        var msgDiv = document.getElementById('skyhshoso-form-message');
        if (!form) return;

        // Get wizard elements
        var wizardContainer = document.querySelector('.skyhshoso-onboarding-wizard');
        if (!wizardContainer) return;

        var step1 = document.getElementById('skyhshoso-wizard-step-1');
        var step2 = document.getElementById('skyhshoso-wizard-step-2');
        var step3 = document.getElementById('skyhshoso-wizard-step-3');
        var progressSteps = document.querySelectorAll('.skyhshoso-wizard-step');
        
        var addedDomain = '';
        var hostingId = form.querySelector('input[name="hosting_id"]').value;
        var nonce = form.querySelector('input[name="skyhshoso_domain_nonce"]').value;

        function updateProgress(stepNum) {
            progressSteps.forEach(function(el) {
                var s = parseInt(el.getAttribute('data-step'));
                if (s < stepNum) {
                    // Completed
                    el.querySelector('.skyhshoso-step-icon').style.background = '#10b981';
                    el.querySelector('.skyhshoso-step-icon').style.color = '#fff';
                    el.querySelector('.skyhshoso-step-icon').innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:16px;height:16px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>';
                    el.style.opacity = '1';
                } else if (s === stepNum) {
                    // Active
                    el.querySelector('.skyhshoso-step-icon').style.background = 'var(--skyhshoso-primary, #2271b1)';
                    el.querySelector('.skyhshoso-step-icon').style.color = '#fff';
                    el.querySelector('.skyhshoso-step-icon').textContent = s;
                    el.style.opacity = '1';
                } else {
                    // Pending
                    el.querySelector('.skyhshoso-step-icon').style.background = '#e5e5e5';
                    el.querySelector('.skyhshoso-step-icon').style.color = '#646970';
                    el.querySelector('.skyhshoso-step-icon').textContent = s;
                    el.style.opacity = '0.5';
                }
            });
        }

        // STEP 1: Add Domain
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = form.querySelector('button[type="submit"]');
            var btnTxt = btn.querySelector('.skyhshoso-button-text');
            var orig = btnTxt.textContent;

            if (msgDiv) {
                msgDiv.innerHTML = '';
                msgDiv.className = 'skyhshoso-message';
            }
            btnTxt.textContent = 'Adding Domain...';
            btn.disabled = true;

            addedDomain = document.getElementById('skyhshoso_domain').value.trim();

            var fd = new FormData(form);
            fd.append('action', 'skyhshoso_add_domain');
            fd.append('nonce', nonce);

            fetch(config.ajaxUrl, {
                method: 'POST',
                body: new URLSearchParams(fd)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    showToast('Domain added and cPanel created successfully.', false);
                    
                    // Proceed to Step 2
                    step1.style.display = 'none';
                    step2.style.display = 'block';
                    updateProgress(2);
                    
                    loadDnsForStep2();
                } else {
                    if (msgDiv) {
                        msgDiv.className = 'skyhshoso-message skyhshoso-message-error';
                        msgDiv.innerHTML = '<p>Error: ' + (d.data ? d.data.message : 'Unknown error') + '</p>';
                    }
                    btnTxt.textContent = orig;
                    btn.disabled = false;
                }
            })
            .catch(function() {
                if (msgDiv) {
                    msgDiv.className = 'skyhshoso-message skyhshoso-message-error';
                    msgDiv.innerHTML = '<p>An error occurred.</p>';
                }
                btnTxt.textContent = orig;
                btn.disabled = false;
            });
        });

        // STEP 2: DNS Loading and Rendering
        var fetchedDnsRecords = [];
        var dnsTableHtml = '';

        function loadDnsForStep2() {
            var container = document.getElementById('skyhshoso-wizard-dns-preview');
            var btnImport = document.getElementById('skyhshoso-btn-import-dns');
            var btnSkip = document.getElementById('skyhshoso-btn-skip-step-2');
            
            btnImport.disabled = true;
            btnSkip.disabled = true;

            var fd = new FormData();
            fd.append('action', 'skyhshoso_cpanel_fetch_external_dns');
            fd.append('hosting_id', hostingId);
            fd.append('domain', addedDomain);
            fd.append('nonce', nonce);
            
            fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
            .then(r => r.json())
            .then(d => {
                btnSkip.disabled = false;
                if (d.success) {
                    var records = d.data.records;
                    var existingZone = d.data.existing_zone;
                    
                    fetchedDnsRecords = [];
                    (records || []).forEach(function(r) {
                        if (['A', 'CNAME', 'MX', 'TXT'].includes(r.type)) {
                            var isRootA = (r.type === 'A' && (r.host === addedDomain || r.host === addedDomain + '.'));
                            var isAlreadyImported = false;
                            
                            if (existingZone && existingZone.length) {
                                existingZone.forEach(function(z) {
                                    var cHost = r.host.endsWith('.') ? r.host : r.host + '.';
                                    if (z.name === cHost && z.type === r.type) {
                                        if (r.type === 'A' && z.address === r.ip) isAlreadyImported = true;
                                        if (r.type === 'CNAME') {
                                            var zTarget = (z.cname || z.record || '').replace(/\.$/, '');
                                            var rTarget = (r.target || '').replace(/\.$/, '');
                                            if (zTarget === rTarget) isAlreadyImported = true;
                                        }
                                        if (r.type === 'TXT') {
                                            var cleanZ = (z.txtdata || '').replace(/^"|"$/g, '');
                                            var cleanR = (r.txt || '').replace(/^"|"$/g, '');
                                            if (cleanZ === cleanR) isAlreadyImported = true;
                                        }
                                        if (r.type === 'MX') {
                                            var zExchange = (z.exchange || '').replace(/\.$/, '');
                                            var rTarget = (r.target || '').replace(/\.$/, '');
                                            if (zExchange === rTarget) isAlreadyImported = true;
                                        }
                                    }
                                });
                            }
                            
                            r.selected = !isRootA && !isAlreadyImported;
                            r.isRootA = isRootA;
                            r.isAlreadyImported = isAlreadyImported;
                            fetchedDnsRecords.push(r);
                        }
                    });

                    if (fetchedDnsRecords.length === 0) {
                        container.innerHTML = `<div style="padding: 20px; text-align: center; color: #6b7280;">No external records found.</div>`;
                        btnImport.disabled = true;
                    } else {
                        btnImport.disabled = false;
                        var html = `
                            <table style="width:100%; border-collapse:collapse; text-align:left;">
                                <thead style="background:#f3f4f6;">
                                    <tr>
                                        <th style="padding:10px 16px; width:40px;"><input type="checkbox" id="skyhshoso-wizard-dns-select-all" checked></th>
                                        <th style="padding:10px 16px; font-weight:600; color:#4b5563; font-size:12px;">Type</th>
                                        <th style="padding:10px 16px; font-weight:600; color:#4b5563; font-size:12px;">Name</th>
                                        <th style="padding:10px 16px; font-weight:600; color:#4b5563; font-size:12px;">Value</th>
                                    </tr>
                                </thead>
                                <tbody>
                        `;
                        
                        fetchedDnsRecords.forEach(function(r, index) {
                            var val = r.ip || r.target || r.txt || '';
                            if (r.type === 'MX') val = (r.pri || 0) + ' ' + val;
                            
                            var rowBg = r.selected ? '' : (r.isAlreadyImported ? 'background:#f0fdf4;' : 'background:#fef2f2;');
                            var checkboxState = r.selected ? 'checked' : '';
                            
                            var titleText = '';
                            var disabledState = '';
                            var badgeHtml = '';
                            
                            if (r.isRootA) {
                                titleText = 'Root A record excluded to point to local server';
                                disabledState = 'disabled';
                            } else if (r.isAlreadyImported) {
                                titleText = 'Already exists in cPanel';
                                badgeHtml = '<span style="background:#dcfce7; color:#166534; padding:2px 6px; border-radius:12px; font-size:10px; font-weight:600; margin-left:8px;">Exists</span>';
                            }
                            
                            html += `<tr style="border-top:1px solid #e5e7eb; ${rowBg}" title="${titleText}">
                                <td style="padding:10px 16px;"><input type="checkbox" class="skyhshoso-wizard-dns-cb" data-index="${index}" ${checkboxState} ${disabledState}></td>
                                <td style="padding:10px 16px; font-weight:500; font-size:13px; color:#374151;">${escapeHtml(r.type)}${badgeHtml}</td>
                                <td style="padding:10px 16px; font-size:13px; color:#4b5563;">${escapeHtml(r.host)}</td>
                                <td style="padding:10px 16px; font-size:13px; color:#4b5563; word-break:break-all;">${escapeHtml(val)}</td>
                            </tr>`;
                        });
                        html += `</tbody></table>`;
                        container.innerHTML = html;

                        var selectAllCb = document.getElementById('skyhshoso-wizard-dns-select-all');
                        if (selectAllCb) {
                            selectAllCb.addEventListener('change', function() {
                                var cbs = container.querySelectorAll('.skyhshoso-wizard-dns-cb:not(:disabled)');
                                cbs.forEach(cb => cb.checked = selectAllCb.checked);
                            });
                        }
                    }
                } else {
                    container.innerHTML = `<div style="padding: 20px; text-align: center; color: #ef4444;">Error fetching DNS records.</div>`;
                    btnImport.disabled = true;
                }
            })
            .catch(e => {
                btnSkip.disabled = false;
                container.innerHTML = `<div style="padding: 20px; text-align: center; color: #ef4444;">Connection error fetching DNS.</div>`;
                btnImport.disabled = true;
            });
        }

        // STEP 2: Import DNS Button
        document.getElementById('skyhshoso-btn-import-dns').addEventListener('click', function() {
            var btn = this;
            var cbs = document.querySelectorAll('.skyhshoso-wizard-dns-cb');
            var selectedRecords = [];
            
            cbs.forEach(function(cb) {
                if (cb.checked) {
                    selectedRecords.push(fetchedDnsRecords[parseInt(cb.getAttribute('data-index'))]);
                }
            });

            if (selectedRecords.length === 0) {
                showToast('No records selected.', true);
                return;
            }

            btn.disabled = true;
            btn.querySelector('.skyhshoso-button-text').textContent = 'Importing...';

            var fd = new FormData();
            fd.append('action', 'skyhshoso_cpanel_import_dns');
            fd.append('hosting_id', hostingId);
            fd.append('domain', addedDomain);
            fd.append('records', JSON.stringify(selectedRecords));
            fd.append('nonce', nonce);
            
            fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
            .then(r => r.json())
            .then(d => {
                if (d.success) {
                    showToast(d.data.message, false);
                    // Proceed to Step 3
                    step2.style.display = 'none';
                    step3.style.display = 'block';
                    updateProgress(3);
                } else {
                    showToast('Error importing DNS: ' + d.data.message, true);
                    btn.disabled = false;
                    btn.querySelector('.skyhshoso-button-text').textContent = 'Import DNS & Continue';
                }
            })
            .catch(e => {
                showToast('Connection error.', true);
                btn.disabled = false;
                btn.querySelector('.skyhshoso-button-text').textContent = 'Import DNS & Continue';
            });
        });

        // STEP 2: Skip Button
        document.getElementById('skyhshoso-btn-skip-step-2').addEventListener('click', function() {
            step2.style.display = 'none';
            step3.style.display = 'block';
            updateProgress(3);
        });

        // STEP 3: Verify and Finish
        document.getElementById('skyhshoso-btn-verify-domain').addEventListener('click', function() {
            var btn = this;
            btn.disabled = true;
            btn.querySelector('.skyhshoso-button-text').textContent = 'Verifying...';

            // To verify properly without an external ping service, we can just finish
            // (or if you have an endpoint, call it here. For now, we assume finish).
            setTimeout(function() {
                location.reload();
            }, 1000);
        });

        // STEP 3: Skip Button
        document.getElementById('skyhshoso-btn-skip-step-3').addEventListener('click', function() {
            if (confirm('Warning: Without pointing your nameservers or IP, your website will not work from this server. Are you sure you want to continue?')) {
                location.reload();
            }
        });
    }

    /**
     * 7. cPanel Login (Injecting extracted nonces)
     */
    function initCPanelLogin() {
        var btn = document.getElementById('skyhshoso-cpanel-login-btn');
        if (!btn) return;

        btn.addEventListener('click', function() {
            var txt = btn.querySelector('.skyhshoso-button-text');
            var orig = txt.textContent;
            txt.textContent = 'Loading...';
            btn.disabled = true;

            var fd = new FormData();
            fd.append('action', 'skyhshoso_generate_cpanel_login_url');
            fd.append('hosting_id', btn.getAttribute('data-hosting-id'));
            // CRITICAL FIX: Load nonce from data attribute
            fd.append('nonce', btn.getAttribute('data-nonce'));

            fetch(config.ajaxUrl, {
                method: 'POST',
                body: new URLSearchParams(fd)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success && d.data && d.data.login_url) {
                    window.open(d.data.login_url, '_blank');
                } else {
                    alert('Failed to generate login URL: ' + (d.data ? d.data.message : 'Unauthorized'));
                }
                txt.textContent = orig;
                btn.disabled = false;
            })
            .catch(function() {
                alert('A connection error occurred.');
                txt.textContent = orig;
                btn.disabled = false;
            });
        });
    }

    /**
     * 8. Collaborator Management (Unified Controller)
     */
    function initCollaborators() {
        var openBtn = document.getElementById('skyhshoso-new-collaborator-btn');
        var cancelBtn = document.getElementById('skyhshoso-cancel-invite');
        var formCont = document.getElementById('skyhshoso-collaborator-form-container');
        var listCont = document.getElementById('skyhshoso-collaborator-lists');
        
        var invForm = document.getElementById('skyhshoso-invite-user-form');
        var msgDiv = document.getElementById('skyhshoso-invite-message');
        var mailInp = document.getElementById('invitee_email');

        // Styling interactions
        if (mailInp) {
            var handleActive = function() {
                if (mailInp.value.trim() !== '') {
                    mailInp.parentElement.classList.add('has-value');
                } else {
                    mailInp.parentElement.classList.remove('has-value');
                }
            };
            mailInp.addEventListener('focus', function() { this.parentElement.classList.add('focused'); });
            mailInp.addEventListener('blur', function() { this.parentElement.classList.remove('focused'); handleActive(); });
            mailInp.addEventListener('input', handleActive);
            handleActive();
        }

        // Toggle view
        if (openBtn && formCont) {
            openBtn.addEventListener('click', function() {
                formCont.style.display = 'block';
                if (listCont) listCont.style.display = 'none';
            });
        }
        if (cancelBtn && formCont) {
            cancelBtn.addEventListener('click', function() {
                formCont.style.display = 'none';
                if (listCont) listCont.style.display = 'block';
            });
        }

        // Form Submission
        if (invForm) {
            invForm.addEventListener('submit', function(e) {
                e.preventDefault();
                var sBtn = invForm.querySelector('button[type="submit"]');
                var sTxt = sBtn.querySelector('.skyhshoso-button-text');
                var orig = sTxt.textContent;

                if (msgDiv) { msgDiv.style.display = 'none'; msgDiv.innerHTML = ''; }
                sTxt.textContent = 'Sending...';
                sBtn.disabled = true;

                var email = document.getElementById('invitee_email').value;
                
                var fd = new FormData();
                fd.append('action', 'skyhshoso_invite_user');
                fd.append('invitee_email', email);
                fd.append('nonce', config.collaboratorNonce);

                fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.success) {
                        if (msgDiv) {
                            msgDiv.className = 'skyhshoso-message skyhshoso-message-success';
                            msgDiv.innerHTML = '<p>' + d.data.message + '</p>';
                            msgDiv.style.display = 'block';
                        }
                        invForm.reset();
                        refreshList();
                        setTimeout(function() {
                            formCont.style.display = 'none';
                            if (listCont) listCont.style.display = 'block';
                        }, 1500);
                    } else {
                        if (msgDiv) {
                            msgDiv.className = 'skyhshoso-message skyhshoso-message-error';
                            msgDiv.innerHTML = '<p>Error: ' + d.data.message + '</p>';
                            msgDiv.style.display = 'block';
                        }
                    }
                    sTxt.textContent = orig;
                    sBtn.disabled = false;
                })
                .catch(function() {
                    if (msgDiv) {
                        msgDiv.className = 'skyhshoso-message skyhshoso-message-error';
                        msgDiv.innerHTML = '<p>An error occurred.</p>';
                        msgDiv.style.display = 'block';
                    }
                    sTxt.textContent = orig;
                    sBtn.disabled = false;
                });
            });
        }

        // Removal Handling via delegation
        document.addEventListener('click', function(e) {
            var lk = e.target.closest('.skyhshoso-remove-invite');
            if (!lk) return;
            e.preventDefault();
            
            if (!confirm('Are you sure you want to remove this collaborator?')) return;
            
            var uid = lk.getAttribute('data-user-id');
            var fd = new FormData();
            fd.append('action', 'skyhshoso_remove_invite');
            fd.append('user_id', uid);
            fd.append('nonce', config.collaboratorNonce);

            fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) refreshList();
                else alert('Error: ' + d.data.message);
            });
        });

        // Inner list refresh helper
        function refreshList() {
            if (!listCont) return;
            var fd = new FormData();
            fd.append('action', 'skyhshoso_get_collaborator_data');
            fd.append('nonce', config.collaboratorNonce);

            fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d.success) return;
                listCont.innerHTML = '';
                var loaded = false;

                // 1. Render Invited Users
                if (d.data.skyhshoso_invited_users && d.data.skyhshoso_invited_users.length > 0) {
                    loaded = true;
                    var sec = document.createElement('div');
                    sec.className = 'skyhshoso-collaborator-section';
                    sec.innerHTML = '<h3 class="skyhshoso-collaborator-title">Users You Invited</h3>' +
                                    '<div class="skyhshoso-table-wrapper skyhshoso-collaborator-table-wrapper">' +
                                    '<table class="skyhshoso-table skyhshoso-collaborator-table">' +
                                    '<thead><tr><th class="skyhshoso-column-name">Email</th><th class="skyhshoso-column-action">Action</th></tr></thead>' +
                                    '<tbody></tbody></table></div>';
                    
                    var tb = sec.querySelector('tbody');
                    d.data.skyhshoso_invited_users.forEach(function(u) {
                        var r = document.createElement('tr');
                        r.className = 'skyhshoso-collaborator-row';
                        r.innerHTML = '<td class="skyhshoso-column-name">' + escapeHtml(u.email) + '</td>' +
                                      '<td class="skyhshoso-column-action"><a href="#" class="skyhshoso-action-link skyhshoso-remove-invite" data-user-id="' + u.id + '">Remove</a></td>';
                        tb.appendChild(r);
                    });
                    listCont.appendChild(sec);
                }

                // 2. Render Inviting Users
                if (d.data.skyhshoso_invited_by && d.data.skyhshoso_invited_by.length > 0) {
                    loaded = true;
                    var sec2 = document.createElement('div');
                    sec2.className = 'skyhshoso-collaborator-section';
                    sec2.innerHTML = '<h3 class="skyhshoso-collaborator-title">Users Who Invited You</h3>' +
                                     '<div class="skyhshoso-table-wrapper skyhshoso-collaborator-table-wrapper">' +
                                     '<table class="skyhshoso-table skyhshoso-collaborator-table">' +
                                     '<thead><tr><th class="skyhshoso-column-name">Email</th><th class="skyhshoso-column-action">Action</th></tr></thead>' +
                                     '<tbody></tbody></table></div>';
                    
                    var tb2 = sec2.querySelector('tbody');
                    d.data.skyhshoso_invited_by.forEach(function(u) {
                        var r2 = document.createElement('tr');
                        r2.className = 'skyhshoso-collaborator-row';
                        r2.innerHTML = '<td class="skyhshoso-column-name">' + escapeHtml(u.email) + '</td>' +
                                       '<td class="skyhshoso-column-action"><a href="#" class="skyhshoso-action-link skyhshoso-remove-invite" data-user-id="' + u.id + '">Remove</a></td>';
                        tb2.appendChild(r2);
                    });
                    listCont.appendChild(sec2);
                }

                if (!loaded) {
                    listCont.innerHTML = '<div class="skyhshoso-empty-message">No collaborators found. Click "Invite User" to add a collaborator.</div>';
                }
            });
        }

        function escapeHtml(text) {
            var div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    }

    /**
     * 9. Subscription Variation Switcher (Dropdown → Checkout)
     *
     * User selects a variation from the dropdown, clicks "Switch Plan",
     * AJAX adds the switch item to cart, then JS redirects to checkout.
     * Payment and switch processing are handled by the existing switcher.
     */
    function initSubscriptionSwitcher() {
        var containers = document.querySelectorAll('.skyhshoso-switch-container');
        if (!containers.length) return;

        containers.forEach(function(container) {
            var subId     = container.getAttribute('data-subscription-id');
            var select    = container.querySelector('.skyhshoso-switch-select');
            var switchBtn = container.querySelector('.skyhshoso-switch-btn');
            var btnText   = container.querySelector('.skyhshoso-switch-btn-text');
            var spinner   = container.querySelector('.skyhshoso-switch-spinner');
            var msgDiv    = container.querySelector('.skyhshoso-switch-message');

            if (!select || !switchBtn) return;

            // Find the initial (current) value.
            var currentOption = select.querySelector('option[data-current="1"]');
            var currentValue  = currentOption ? currentOption.value : select.value;

            // Show/hide button when a different variation is selected.
            select.addEventListener('change', function() {
                if (this.value !== currentValue) {
                    switchBtn.style.display = 'inline-flex';
                    if (msgDiv) {
                        msgDiv.style.display = 'none';
                        msgDiv.innerHTML = '';
                    }
                } else {
                    switchBtn.style.display = 'none';
                }
            });

            // Switch button → add to cart via AJAX → redirect to checkout.
            switchBtn.addEventListener('click', function() {
                var newVariationId = select.value;
                if (newVariationId === currentValue) return;

                // Show loading state.
                btnText.style.display = 'none';
                spinner.style.display = 'inline-block';
                switchBtn.disabled = true;
                select.disabled = true;

                var fd = new FormData();
                fd.append('action', 'skyhshoso_switch_to_cart');
                fd.append('subscription_id', subId);
                fd.append('new_variation_id', newVariationId);
                fd.append('nonce', config.switchNonce);

                fetch(config.ajaxUrl, {
                    method: 'POST',
                    body: new URLSearchParams(fd)
                })
                .then(function(r) {
                    return r.json();
                })
                .then(function(d) {
                    if (d.success && d.data.checkout_url) {
                        // Redirect to checkout for payment.
                        window.location.href = d.data.checkout_url;
                    } else {
                        // Show error — reset loading state.
                        spinner.style.display = 'none';
                        btnText.style.display = 'inline';
                        switchBtn.disabled = false;
                        select.disabled = false;

                        var errMsg = (d.data && d.data.message) || 'Unknown error from server.';

                        if (msgDiv) {
                            msgDiv.className = 'skyhshoso-switch-message skyhshoso-switch-error';
                            msgDiv.innerHTML = errMsg;
                            msgDiv.style.display = 'block';
                        }
                    }
                })
                .catch(function(err) {
                    spinner.style.display = 'none';
                    btnText.style.display = 'inline';
                    switchBtn.disabled = false;
                    select.disabled = false;

                    if (msgDiv) {
                        msgDiv.className = 'skyhshoso-switch-message skyhshoso-switch-error';
                        msgDiv.innerHTML = 'Connection error: ' + (err.message || err);
                        msgDiv.style.display = 'block';
                    }
                });
            });
        });
    }

    /**
     * 10. Dashboard tab stats grid (quick summary)
     */
    function initDashboardStats() {
        document.querySelectorAll('[id^="skyhshoso-stats-grid-"]').forEach(function(grid) {
            var hostingId = grid.getAttribute('data-hosting-id');
            var nonce = grid.getAttribute('data-nonce');
            var fd = new FormData();
            fd.append('action', 'skyhshoso_get_cpanel_stats');
            fd.append('hosting_id', hostingId);
            fd.append('nonce', nonce);
            fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d.success) return;
                var stats = d.data.stats || {};
                var usage = d.data.usage || {};
                var wpSites = stats.wordpress_sites || [];
                var diskPct = 0;
                if (usage && usage.disk_limit > 0) diskPct = Math.round((usage.disk_used / usage.disk_limit) * 100);
                grid.innerHTML =
                    '<div class="skyhshoso-stat-card"><span class="skyhshoso-stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg></span><span class="skyhshoso-stat-value">' + (diskPct > 0 ? diskPct + '%' : '-') + '</span><span class="skyhshoso-stat-label">Disk Usage</span></div>' +
                    '<div class="skyhshoso-stat-card"><span class="skyhshoso-stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg></span><span class="skyhshoso-stat-value">' + (stats.email_accounts ? stats.email_accounts.length : 0) + '</span><span class="skyhshoso-stat-label">Email</span></div>' +
                    '<div class="skyhshoso-stat-card"><span class="skyhshoso-stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg></span><span class="skyhshoso-stat-value">' + wpSites.length + '</span><span class="skyhshoso-stat-label">WordPress</span></div>' +
                    '<div class="skyhshoso-stat-card"><span class="skyhshoso-stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" /></svg></span><span class="skyhshoso-stat-value">' + (stats.subdomains ? stats.subdomains.length : 0) + '</span><span class="skyhshoso-stat-label">Subdomains</span></div>' +
                    '<div class="skyhshoso-stat-card"><span class="skyhshoso-stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg></span><span class="skyhshoso-stat-value">' + ((stats.addon_domains ? stats.addon_domains.length : 0) + (stats.parked_domains ? stats.parked_domains.length : 0)) + '</span><span class="skyhshoso-stat-label">Addon/Parked</span></div>' +
                    '<div class="skyhshoso-stat-card"><span class="skyhshoso-stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg></span><span class="skyhshoso-stat-value">' + formatBytes(usage && usage.disk_limit ? usage.disk_limit : 0) + '</span><span class="skyhshoso-stat-label">Disk Limit</span></div>';
                var statusEl = document.querySelector('.skyhshoso-cpanel-status');
                if (statusEl) statusEl.textContent = 'Updated';
            });
        });
    }

    /**
     * 11. WHMCS-style cPanel Management Dashboard
     */
    function initCpanelDashboard() {
        var containers = document.querySelectorAll('[id^="skyhshoso-cpanel-manage-"]');
        containers.forEach(function(el) {
            var hostingId = el.getAttribute('data-hosting-id');
            var nonce = el.getAttribute('data-nonce');
            el.innerHTML = '<div style="padding:30px;text-align:center;color:#60768a;"><div class="skyhshoso-spinner"></div><p style="margin-top:12px;">Loading cPanel data...</p></div>';

            fetchManageData(hostingId, nonce, function(data) {
                renderManageDashboard(el, hostingId, nonce, data);
            });
        });
    }

    function fetchManageData(hostingId, nonce, callback) {
        var fd = new FormData();
        fd.append('action', 'skyhshoso_get_cpanel_stats');
        fd.append('hosting_id', hostingId);
        fd.append('nonce', nonce);
        fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
        .then(function(r) { return r.json(); })
        .then(function(d) { if (d.success && callback) callback(d.data); })
        .catch(function() {
            var el = document.getElementById('skyhshoso-cpanel-manage-' + hostingId);
            if (el) el.innerHTML = '<div style="padding:30px;text-align:center;color:#d63638;">Failed to load cPanel data.</div>';
        });
    }

    function renderManageDashboard(el, hostingId, nonce, data) {
        var stats = data.stats || {};
        var usage = data.usage || {};
        var wpSites = stats.wordpress_sites || [];

        var diskPct = 0;
        if (usage && usage.disk_limit > 0) diskPct = Math.round((usage.disk_used / usage.disk_limit) * 100);
        
        var addonCount = stats.addon_domains ? stats.addon_domains.length : 0;
        var parkedCount = stats.parked_domains ? stats.parked_domains.length : 0;
        var maxAddons = (usage && usage.maxaddons && usage.maxaddons !== 'unlimited') ? parseInt(usage.maxaddons, 10) : -1;
        var maxParked = (usage && usage.maxparked && usage.maxparked !== 'unlimited') ? parseInt(usage.maxparked, 10) : -1;
        
        var connectedDomains = addonCount + parkedCount;
        var domainLimit = 'Unlimited';
        if (maxAddons !== -1 || maxParked !== -1) {
            domainLimit = (maxAddons !== -1 ? maxAddons : 0) + (maxParked !== -1 ? maxParked : 0);
        }
        
        var domainPct = 0;
        if (domainLimit !== 'Unlimited' && domainLimit > 0) {
            domainPct = Math.round((connectedDomains / domainLimit) * 100);
        }

        var html = '';

        // Resource usage bars
        html += '<div style="margin-top:20px;padding-top:20px;border-top:1px solid #e5e5e5;">';
        html += '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;"><h3 style="font-size:18px;font-weight:700;margin:0;color:#111518;">Hosting Dashboard</h3><button class="skyhshoso-manage-refresh skyhshoso-cpanel-refresh-btn" data-hosting-id="' + hostingId + '" data-nonce="' + nonce + '" style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;">↻ Refresh Data</button></div>';

        html += '<div class="skyhshoso-usage-grid">';
        html += '<div class="skyhshoso-usage-item"><div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:6px;"><span style="font-weight:600;color:#111518;">Disk Usage</span><span style="color:#60768a;">' + formatBytes(usage.disk_used) + ' / ' + formatBytes(usage.disk_limit) + ' (' + diskPct + '%)</span></div><div style="background:#f0f0f1;border-radius:6px;height:24px;overflow:hidden;"><div style="background:' + (diskPct > 90 ? '#d63638' : '#2271b1') + ';width:' + Math.min(diskPct, 100) + '%;height:100%;border-radius:6px;transition:width 0.3s;"></div></div></div>';
        html += '<div class="skyhshoso-usage-item"><div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:6px;"><span style="font-weight:600;color:#111518;">Connected Domains</span><span style="color:#60768a;">' + connectedDomains + ' / ' + domainLimit + (domainLimit !== 'Unlimited' ? ' (' + domainPct + '%)' : '') + '</span></div><div style="background:#f0f0f1;border-radius:6px;height:24px;overflow:hidden;"><div style="background:' + (domainPct > 90 ? '#d63638' : '#2271b1') + ';width:' + Math.min(domainPct, 100) + '%;height:100%;border-radius:6px;transition:width 0.3s;"></div></div></div>';
        html += '</div>';

        // Quick stats bar
        html += '<div class="skyhshoso-quick-stats" style="display:flex;gap:20px;margin:20px 0;padding:16px 20px;background:#f9fafb;border-radius:12px;">';
        html += '<div><span style="font-size:20px;font-weight:700;color:#111518;">' + (stats.email_accounts ? stats.email_accounts.length : 0) + '</span><span style="display:block;font-size:12px;color:#60768a;">Email Accounts</span></div>';
        html += '<div><span style="font-size:20px;font-weight:700;color:#111518;">' + wpSites.length + '</span><span style="display:block;font-size:12px;color:#60768a;">WordPress</span></div>';
        html += '<div><span style="font-size:20px;font-weight:700;color:#111518;">' + (stats.subdomains ? stats.subdomains.length : 0) + '</span><span style="display:block;font-size:12px;color:#60768a;">Subdomains</span></div>';
        html += '<div><span style="font-size:20px;font-weight:700;color:#111518;">' + ((stats.addon_domains ? stats.addon_domains.length : 0) + (stats.parked_domains ? stats.parked_domains.length : 0)) + '</span><span style="display:block;font-size:12px;color:#60768a;">Addon/Parked</span></div>';
        html += '</div>';

        // WHMCS-style icon cards
        html += '<div class="skyhshoso-cpanel-cards">';
        var cards = [
            { icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>', label: 'Email Accounts', section: 'email', desc: 'View and manage email accounts' },
            { icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>', label: 'WordPress', section: 'wordpress', desc: 'WordPress installations via Softaculous' },
            { icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" /></svg>', label: 'File Manager', section: 'filemanager', desc: 'Browse and manage files' },
            { icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.58 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.58 4 8 4s8-1.79 8-4M4 7c0-2.21 3.58-4 8-4s8 1.79 8 4m0 5c0 2.21-3.58 4-8 4s-8-1.79-8-4" /></svg>', label: 'Databases', section: 'databases', desc: 'MySQL databases and users' },
            { icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>', label: 'SSL/TLS', section: 'ssl', desc: 'SSL certificates and security' },
            { icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" /></svg>', label: 'Domains', section: 'domains', desc: 'Manage domains and subdomains' },
            { icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" /></svg>', label: 'DNS Editor', section: 'dns', desc: 'Manage DNS zone records' },
            { icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg>', label: 'FTP Accounts', section: 'ftp', desc: 'FTP access management' },
        ];
        cards.forEach(function(card) {
            html += '<div class="skyhshoso-cpanel-card" data-section="' + card.section + '" data-hosting-id="' + hostingId + '" data-nonce="' + nonce + '">';
            html += '<div class="skyhshoso-cpanel-card-icon">' + card.icon + '</div>';
            html += '<div class="skyhshoso-cpanel-card-label">' + card.label + '</div>';
            html += '<div class="skyhshoso-cpanel-card-desc">' + card.desc + '</div>';
            html += '</div>';
        });
        html += '</div>';

        // Active Domains (Inline in dashboard)
        var allDomains = [];
        var mainDomain = data.domain || '';
        if (mainDomain) allDomains.push({ domain: mainDomain, type: 'Main' });
        (stats.addon_domains || []).forEach(function(d) { allDomains.push({ domain: d.domain || d, type: 'Addon' }); });
        (stats.parked_domains || []).forEach(function(d) { allDomains.push({ domain: d.domain || d, type: 'Parked' }); });
        
        if (allDomains.length > 0) {
            html += '<div style="margin-top:24px;">';
            html += '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">';
            html += '<h4 style="font-size:15px;font-weight:600;margin:0;color:#111518;">Active Domains</h4>';
            html += '<button class="skyhshoso-inline-add-domain-btn skyhshoso-button skyhshoso-button-primary" data-hosting-id="' + hostingId + '" data-nonce="' + nonce + '" style="background-color:#2563eb !important; color:#ffffff !important; border:none !important; padding:6px 12px !important; border-radius:6px !important; font-size:12px !important; cursor:pointer !important;">+ Add Domain</button>';
            html += '</div>';
            
            html += '<div style="background:#fff; border-radius:8px; border:1px solid #e5e7eb; overflow:hidden;">';
            html += '<table style="width:100%; border-collapse:collapse; text-align:left;">';
            html += '<thead style="background:#f3f4f6;"><tr style="border-bottom:1px solid #e5e7eb;"><th style="padding:10px 16px; font-weight:600; color:#6b7280; font-size:12px; text-transform:uppercase;">Domain</th><th style="padding:10px 16px; font-weight:600; color:#6b7280; font-size:12px; text-transform:uppercase;">Type</th><th style="padding:10px 16px; font-weight:600; color:#6b7280; font-size:12px; text-transform:uppercase; text-align:right;">Actions</th></tr></thead>';
            html += '<tbody>';
            
            allDomains.forEach(function(d) {
                var badgeStyle = 'background:#dbeafe; color:#1e40af;';
                if (d.type === 'Addon') badgeStyle = 'background:#dcfce7; color:#166534;';
                else if (d.type === 'Parked') badgeStyle = 'background:#fef3c7; color:#92400e;';
                
                html += '<tr style="border-bottom:1px solid #e5e7eb;">';
                html += '<td style="padding:12px 16px; font-weight:500; color:#111827;">' + escapeHtml(d.domain) + '</td>';
                html += '<td style="padding:12px 16px;"><span style="padding:2px 8px; border-radius:12px; font-size:11px; font-weight:500; ' + badgeStyle + '">' + escapeHtml(d.type) + '</span></td>';
                html += '<td style="padding:12px 16px; text-align:right;"><button class="skyhshoso-inline-add-domain-btn" data-hosting-id="' + hostingId + '" data-nonce="' + nonce + '" style="background:none; border:1px solid #d1d5db; border-radius:6px; padding:4px 10px; font-size:12px; cursor:pointer; color:#374151;">Manage DNS</button></td>';
                html += '</tr>';
            });
            html += '</tbody></table></div></div>';
        }

        // WordPress sites
        if (wpSites.length > 0) {
            html += '<div style="margin-top:24px;"><h4 style="font-size:15px;font-weight:600;margin:0 0 12px 0;color:#111518;">WordPress Installations</h4><div class="skyhshoso-wp-list">';
            wpSites.forEach(function(site) {
                var btnHtml = '';
                if (site.insid) {
                    btnHtml = '<button class="skyhshoso-wp-admin-btn skyhshoso-wp-sso-btn" data-hosting-id="' + hostingId + '" data-nonce="' + nonce + '" data-insid="' + escapeHtml(site.insid) + '" style="border:none;cursor:pointer;">Log in</button>';
                } else {
                    btnHtml = '<a href="' + escapeHtml(site.admin_url) + '" target="_blank" class="skyhshoso-wp-admin-btn" style="text-decoration:none;display:inline-flex;align-items:center;justify-content:center;">Log in</a>';
                }
                html += '<div class="skyhshoso-wp-item">' +
                        '<a href="' + escapeHtml(site.site_url) + '" target="_blank" style="font-weight:600;color:#2271b1;text-decoration:none;">' + escapeHtml(site.site_url) + '</a>' +
                        '<div style="display:flex;gap:8px;">' +
                        btnHtml +
                        '</div>' +
                        '</div>';
            });
            html += '</div></div>';
        }

        html += '</div>';
        el.innerHTML = html;

        // Wire up refresh button
        var refreshBtn = el.querySelector('.skyhshoso-manage-refresh');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function() {
                refreshBtn.textContent = '↻ Refreshing...';
                refreshBtn.disabled = true;
                el.innerHTML = '<div style="padding:30px;text-align:center;color:#60768a;"><div class="skyhshoso-spinner"></div><p style="margin-top:12px;">Refreshing data...</p></div>';
                var fd = new FormData();
                fd.append('action', 'skyhshoso_refresh_cpanel_stats');
                fd.append('hosting_id', hostingId);
                fd.append('nonce', nonce);
                fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.success) renderManageDashboard(el, hostingId, nonce, d.data);
                    else el.innerHTML = '<div style="padding:30px;text-align:center;color:#d63638;">Refresh failed.</div>';
                })
                .catch(function() { el.innerHTML = '<div style="padding:30px;text-align:center;color:#d63638;">Connection error.</div>'; });
            });
        }

        // Wire up inline domain buttons
        el.querySelectorAll('.skyhshoso-inline-add-domain-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var hId = btn.getAttribute('data-hosting-id');
                var n = btn.getAttribute('data-nonce');
                openDomainManager(hId, n);
            });
        });

        // Wire up card clicks for cPanel deep links
        el.querySelectorAll('.skyhshoso-cpanel-card').forEach(function(card) {
            card.addEventListener('click', function() {
                var section = card.getAttribute('data-section');
                var hId = card.getAttribute('data-hosting-id');
                var n = card.getAttribute('data-nonce');
                var iconContainer = card.querySelector('.skyhshoso-cpanel-card-icon');
                var origHtml = iconContainer.innerHTML;

                if (section === 'domains') {
                    openDomainManager(hId, n);
                    return;
                }

                card.classList.add('skyhshoso-cpanel-card-loading');
                iconContainer.innerHTML = '<svg class="skyhshoso-spinner-svg" viewBox="0 0 50 50" style="width:24px;height:24px;animation:skyhshoso-spin 1s linear infinite;"><circle cx="25" cy="25" r="20" fill="none" stroke-width="5" stroke="#2563eb" stroke-linecap="round"></circle></svg>';

                var fd = new FormData();
                fd.append('action', 'skyhshoso_get_cpanel_section_url');
                fd.append('hosting_id', hId);
                fd.append('section', section);
                fd.append('nonce', n);

                fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    card.classList.remove('skyhshoso-cpanel-card-loading');
                    iconContainer.innerHTML = origHtml;
                    console.log('=== SKYHS CPANEL SECTION RESPONSE ===', d);
                    if (d.success && d.data && d.data.url) {
                        console.log('Opening section URL:', d.data.url);
                        window.open(d.data.url, '_blank');
                    } else {
                        alert('Could not open this section. Try logging in to cPanel directly.');
                    }
                })
                .catch(function(err) {
                    card.classList.remove('skyhshoso-cpanel-card-loading');
                    iconContainer.innerHTML = origHtml;
                    console.error('Connection error or failure:', err);
                    alert('Connection error.');
                });
            });
        });

        // Wire up WP SSO button clicks
        el.querySelectorAll('.skyhshoso-wp-sso-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var hId = btn.getAttribute('data-hosting-id');
                var n = btn.getAttribute('data-nonce');
                var insid = btn.getAttribute('data-insid') || '';
                var origText = btn.textContent;

                btn.disabled = true;
                btn.textContent = 'Connecting...';

                var fd = new FormData();
                fd.append('action', 'skyhshoso_get_cpanel_section_url');
                fd.append('hosting_id', hId);
                fd.append('section', 'wordpress');
                fd.append('nonce', n);
                if (insid) {
                    fd.append('insid', insid);
                }

                fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    btn.disabled = false;
                    btn.textContent = origText;
                    console.log('=== SKYHS WORDPRESS SSO RESPONSE ===', d);
                    if (d.success && d.data && d.data.url) {
                        console.log('Opening Softaculous WP URL:', d.data.url);
                        window.open(d.data.url, '_blank');
                    } else {
                        alert('Could not auto-login. Try logging in to cPanel directly.');
                    }
                })
                .catch(function(err) {
                    btn.disabled = false;
                    btn.textContent = origText;
                    console.error('SSO connection error:', err);
                    alert('Connection error.');
                });
            });
        });
    }

    function formatBytes(bytes) {
        if (!bytes || bytes === 0) return '0 B';
        var units = ['B', 'KB', 'MB', 'GB', 'TB'];
        var i = Math.floor(Math.log(bytes) / Math.log(1024));
        return (bytes / Math.pow(1024, i)).toFixed(1) + ' ' + units[i];
    }

    function escapeHtml(text) {
        if (!text) return '';
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * cPanel Domain Manager
     */
    function openDomainManager(hostingId, nonce) {
        // Create modal overlay if it doesn't exist
        var modalId = 'skyhshoso-domain-manager-modal-' + hostingId;
        var modal = document.getElementById(modalId);
        
        if (!modal) {
            modal = document.createElement('div');
            modal.id = modalId;
            modal.className = 'skyhshoso-modal';
            modal.innerHTML = `
                <div class="skyhshoso-modal-content" style="max-width:800px; width:95%; max-height:90vh; overflow-y:auto; border-radius:12px; box-shadow:0 10px 25px rgba(0,0,0,0.2);">
                    <div class="skyhshoso-modal-header" style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e5e7eb; padding:20px 24px; background:#fff; border-top-left-radius:12px; border-top-right-radius:12px;">
                        <h2 style="margin:0; font-size:20px; font-weight:700; color:#111827;">Domain Manager</h2>
                        <button class="skyhshoso-modal-close" style="background:none; border:none; font-size:24px; cursor:pointer; color:#6b7280;">&times;</button>
                    </div>
                    <div class="skyhshoso-modal-body" style="padding:24px; background:#f9fafb;">
                        <div id="skyhshoso-domain-manager-content-${hostingId}" style="text-align:center; padding:40px;">
                            <div class="skyhshoso-spinner"></div>
                            <p style="margin-top:16px; color:#6b7280;">Loading domains...</p>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
            
            modal.querySelector('.skyhshoso-modal-close').addEventListener('click', function() {
                modal.style.display = 'none';
            });
        }
        
        modal.style.display = 'flex';
        
        // Fetch Domain Data
        var fd = new FormData();
        fd.append('action', 'skyhshoso_cpanel_domain_manager_data');
        fd.append('hosting_id', hostingId);
        fd.append('nonce', nonce);
        
        fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                renderDomainManager(hostingId, nonce, d.data);
            } else {
                document.getElementById('skyhshoso-domain-manager-content-' + hostingId).innerHTML = '<div style="color:#ef4444; padding:20px;">' + escapeHtml(d.data.message || 'Error loading domains.') + '</div>';
            }
        })
        .catch(e => {
            document.getElementById('skyhshoso-domain-manager-content-' + hostingId).innerHTML = '<div style="color:#ef4444; padding:20px;">Connection error.</div>';
        });
    }
    
    function renderDomainManager(hostingId, nonce, data) {
        var container = document.getElementById('skyhshoso-domain-manager-content-' + hostingId);
        var html = '';
        
        // Active Domains Table
        html += '<div style="background:#fff; border-radius:8px; border:1px solid #e5e7eb; margin-bottom:24px; overflow:hidden;">';
        html += '<div style="padding:16px 20px; border-bottom:1px solid #e5e7eb; background:#f3f4f6; display:flex; justify-content:space-between; align-items:center;">';
        html += '<h3 style="margin:0; font-size:16px; font-weight:600; color:#374151;">Active Domains</h3>';
        html += '<button id="skyhshoso-show-add-domain-' + hostingId + '" class="skyhshoso-button skyhshoso-button-primary" style="background-color:#2563eb !important; color:#ffffff !important; border:none !important; padding:8px 16px !important; border-radius:6px !important; font-size:13px !important; font-weight:500 !important; cursor:pointer !important;">+ Add Domain</button>';
        html += '</div>';

        
        html += '<table style="width:100%; border-collapse:collapse; text-align:left;">';
        html += '<thead><tr style="border-bottom:1px solid #e5e7eb;"><th style="padding:12px 20px; font-weight:600; color:#6b7280; font-size:12px; text-transform:uppercase;">Domain</th><th style="padding:12px 20px; font-weight:600; color:#6b7280; font-size:12px; text-transform:uppercase;">Type</th><th style="padding:12px 20px; font-weight:600; color:#6b7280; font-size:12px; text-transform:uppercase;">Actions</th></tr></thead>';
        html += '<tbody>';
        
        // Main Domain
        if (data.main_domain) {
            html += '<tr style="border-bottom:1px solid #e5e7eb;">';
            html += '<td style="padding:16px 20px; font-weight:500; color:#111827;">' + escapeHtml(data.main_domain) + '</td>';
            html += '<td style="padding:16px 20px;"><span style="background:#dbeafe; color:#1e40af; padding:2px 8px; border-radius:12px; font-size:12px; font-weight:500;">Main Domain</span></td>';
            html += '<td style="padding:16px 20px;"><button class="skyhshoso-sync-dns-btn" data-domain="' + escapeHtml(data.main_domain) + '" style="background:none; border:1px solid #d1d5db; border-radius:6px; padding:6px 12px; font-size:13px; cursor:pointer; color:#374151;">Sync DNS</button></td>';
            html += '</tr>';
        }
        
        // Addon Domains
        (data.addon_domains || []).forEach(function(d) {
            html += '<tr style="border-bottom:1px solid #e5e7eb;">';
            html += '<td style="padding:16px 20px; font-weight:500; color:#111827;">' + escapeHtml(d.domain) + '</td>';
            html += '<td style="padding:16px 20px;"><span style="background:#dcfce7; color:#166534; padding:2px 8px; border-radius:12px; font-size:12px; font-weight:500;">Addon</span></td>';
            html += '<td style="padding:16px 20px;"><button class="skyhshoso-sync-dns-btn" data-domain="' + escapeHtml(d.domain) + '" style="background:none; border:1px solid #d1d5db; border-radius:6px; padding:6px 12px; font-size:13px; cursor:pointer; color:#374151;">Sync DNS</button></td>';
            html += '</tr>';
        });
        
        // Parked Domains
        (data.parked_domains || []).forEach(function(d) {
            html += '<tr style="border-bottom:1px solid #e5e7eb;">';
            html += '<td style="padding:16px 20px; font-weight:500; color:#111827;">' + escapeHtml(d.domain) + '</td>';
            html += '<td style="padding:16px 20px;"><span style="background:#fef3c7; color:#92400e; padding:2px 8px; border-radius:12px; font-size:12px; font-weight:500;">Parked (Alias)</span></td>';
            html += '<td style="padding:16px 20px;"><button class="skyhshoso-sync-dns-btn" data-domain="' + escapeHtml(d.domain) + '" style="background:none; border:1px solid #d1d5db; border-radius:6px; padding:6px 12px; font-size:13px; cursor:pointer; color:#374151;">Sync DNS</button></td>';
            html += '</tr>';
        });
        
        html += '</tbody></table></div>';
        
        // Add Domain Form (Hidden by default)
        html += '<div id="skyhshoso-add-domain-form-container-' + hostingId + '" style="display:none; background:#fff; border-radius:8px; border:1px solid #e5e7eb; padding:24px; text-align:left;">';
        html += '<h3 style="margin:0 0 16px 0; font-size:16px; font-weight:600; color:#374151;">Add New Domain</h3>';
        html += '<div style="margin-bottom:16px;">';
        html += '<label style="display:block; margin-bottom:6px; font-weight:500; color:#374151; font-size:14px;">Domain Name</label>';
        html += '<input type="text" id="skyhshoso-new-domain-input-' + hostingId + '" placeholder="example.com" style="width:100%; padding:10px; border:1px solid #d1d5db; border-radius:6px; font-size:14px;">';
        html += '</div>';
        html += '<div style="margin-bottom:20px;">';
        html += '<label style="display:block; margin-bottom:6px; font-weight:500; color:#374151; font-size:14px;">Type</label>';
        html += '<select id="skyhshoso-new-domain-type-' + hostingId + '" style="width:100%; padding:10px; border:1px solid #d1d5db; border-radius:6px; font-size:14px;">';
        html += '<option value="addon">Addon Domain (Separate Website)</option>';
        html += '<option value="parked">Parked Domain / Alias (Points to Main Domain)</option>';
        html += '</select>';
        html += '</div>';
        html += '<div style="display:flex; gap:12px; justify-content:flex-end;">';
        html += '<button id="skyhshoso-cancel-add-domain-' + hostingId + '" style="background:none; border:1px solid #d1d5db; border-radius:6px; padding:8px 16px; font-size:14px; cursor:pointer; color:#374151;">Cancel</button>';
        html += '<button id="skyhshoso-submit-add-domain-' + hostingId + '" class="skyhshoso-button skyhshoso-button-primary" style="background-color:#2563eb !important; color:#ffffff !important; border:none !important; border-radius:6px !important; padding:8px 16px !important; font-size:14px !important; cursor:pointer !important;">Preview & Add Domain</button>';
        html += '</div>';
        html += '</div>';

        
        container.innerHTML = html;
        
        // Events
        var addBtn = document.getElementById(`skyhshoso-show-add-domain-${hostingId}`);
        var cancelBtn = document.getElementById(`skyhshoso-cancel-add-domain-${hostingId}`);
        var formContainer = document.getElementById(`skyhshoso-add-domain-form-container-${hostingId}`);
        var submitBtn = document.getElementById(`skyhshoso-submit-add-domain-${hostingId}`);
        var inputDomain = document.getElementById(`skyhshoso-new-domain-input-${hostingId}`);
        var inputType = document.getElementById(`skyhshoso-new-domain-type-${hostingId}`);
        
        if (addBtn && formContainer) {
            addBtn.addEventListener('click', function() {
                formContainer.style.display = 'block';
                inputDomain.focus();
            });
        }
        
        if (cancelBtn) {
            cancelBtn.addEventListener('click', function() {
                formContainer.style.display = 'none';
                inputDomain.value = '';
            });
        }
        
        if (submitBtn) {
            submitBtn.addEventListener('click', function() {
                var domain = inputDomain.value.trim();
                var type = inputType.value;
                if (!domain) {
                    alert('Please enter a domain name.');
                    return;
                }
                
                submitBtn.disabled = true;
                submitBtn.textContent = 'Fetching DNS...';
                
                // Fetch External DNS
                var fdDns = new FormData();
                fdDns.append('action', 'skyhshoso_cpanel_fetch_external_dns');
                fdDns.append('hosting_id', hostingId);
                fdDns.append('domain', domain);
                fdDns.append('nonce', nonce);
                
                fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fdDns) })
                .then(r => r.json())
                .then(d => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Preview & Add Domain';
                    
                    if (d.success) {
                        showDnsPreview(hostingId, nonce, domain, type, d.data.records, true, d.data.existing_zone);
                    } else {
                        showToast('Error fetching DNS: ' + d.data.message, true);
                    }
                })
                .catch(e => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Preview & Add Domain';
                    alert('Connection error fetching DNS.');
                });
            });
        }
        
        // Sync DNS Buttons
        container.querySelectorAll('.skyhshoso-sync-dns-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var domain = btn.getAttribute('data-domain');
                var origText = btn.textContent;
                btn.disabled = true;
                btn.textContent = 'Fetching...';
                
                var fdDns = new FormData();
                fdDns.append('action', 'skyhshoso_cpanel_fetch_external_dns');
                fdDns.append('hosting_id', hostingId);
                fdDns.append('domain', domain);
                fdDns.append('nonce', nonce);
                
                fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fdDns) })
                .then(r => r.json())
                .then(d => {
                    btn.disabled = false;
                    btn.textContent = origText;
                    if (d.success) {
                        showDnsPreview(hostingId, nonce, domain, null, d.data.records, false, d.data.existing_zone);
                    } else {
                        showToast('Error fetching DNS: ' + d.data.message, true);
                    }
                })
                .catch(e => {
                    btn.disabled = false;
                    btn.textContent = origText;
                    alert('Connection error fetching DNS.');
                });
            });
        });
    }
    
    function showToast(message, isError) {
        var toast = document.createElement('div');
        toast.style.position = 'fixed';
        toast.style.bottom = '20px';
        toast.style.right = '20px';
        toast.style.background = isError ? '#ef4444' : '#10b981';
        toast.style.color = '#fff';
        toast.style.padding = '12px 20px';
        toast.style.borderRadius = '8px';
        toast.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
        toast.style.zIndex = '999999';
        toast.style.fontSize = '14px';
        toast.style.fontWeight = '500';
        toast.textContent = message;
        document.body.appendChild(toast);
        setTimeout(function() {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.5s ease';
            setTimeout(function() { toast.remove(); }, 500);
        }, 4000);
    }

    function showDnsPreview(hostingId, nonce, domain, addType, records, isAddingDomain, existingZone) {
        var modalId = 'skyhshoso-dns-preview-modal';
        var modal = document.getElementById(modalId);
        if (!modal) {
            modal = document.createElement('div');
            modal.id = modalId;
            modal.className = 'skyhshoso-modal';
            document.body.appendChild(modal);
            
            // Allow stacking modals
            modal.style.zIndex = '100010';
        }
        
        // Filter and format records
        var validRecords = [];
        (records || []).forEach(function(r) {
            if (['A', 'CNAME', 'MX', 'TXT'].includes(r.type)) {
                var isRootA = (r.type === 'A' && (r.host === domain || r.host === domain + '.'));
                var isAlreadyImported = false;
                if (existingZone && existingZone.length) {
                    existingZone.forEach(function(z) {
                        var cHost = r.host.endsWith('.') ? r.host : r.host + '.';
                        if (z.name === cHost && z.type === r.type) {
                            if (r.type === 'A' && z.address === r.ip) isAlreadyImported = true;
                            if (r.type === 'CNAME') {
                                var zTarget = (z.cname || z.record || '').replace(/\.$/, '');
                                var rTarget = (r.target || '').replace(/\.$/, '');
                                if (zTarget === rTarget) isAlreadyImported = true;
                            }
                            if (r.type === 'TXT') {
                                var cleanZ = (z.txtdata || '').replace(/^"|"$/g, '');
                                var cleanR = (r.txt || '').replace(/^"|"$/g, '');
                                if (cleanZ === cleanR) isAlreadyImported = true;
                            }
                            if (r.type === 'MX') {
                                var zExchange = (z.exchange || '').replace(/\.$/, '');
                                var rTarget = (r.target || '').replace(/\.$/, '');
                                if (zExchange === rTarget) isAlreadyImported = true;
                            }
                        }
                    });
                }
                
                r.selected = !isRootA && !isAlreadyImported;
                r.isRootA = isRootA;
                r.isAlreadyImported = isAlreadyImported;
                validRecords.push(r);
            }
        });
        
        var html = `
            <div class="skyhshoso-modal-content" style="max-width:700px; width:95%; max-height:90vh; overflow-y:auto; border-radius:12px; box-shadow:0 10px 25px rgba(0,0,0,0.2); background:#fff;">
                <div class="skyhshoso-modal-header" style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e5e7eb; padding:20px 24px; background:#f9fafb; border-top-left-radius:12px; border-top-right-radius:12px;">
                    <h2 style="margin:0; font-size:18px; font-weight:600; color:#111827;">${isAddingDomain ? 'Add Domain & Import DNS' : 'Sync External DNS'} - ${escapeHtml(domain)}</h2>
                    <button class="skyhshoso-modal-close" style="background:none; border:none; font-size:24px; cursor:pointer; color:#6b7280;">&times;</button>
                </div>
                <div class="skyhshoso-modal-body" style="padding:24px; text-align:left;">
                    <p style="margin:0 0 16px 0; color:#4b5563; font-size:14px;">We found the following external DNS records for this domain. Select the ones you want to import into your cPanel zone. <strong style="color:#b91c1c;">The root A record is excluded by default so cPanel can point it to this hosting server.</strong></p>
                    
                    <div style="border:1px solid #e5e7eb; border-radius:8px; overflow:hidden; margin-bottom:24px;">
                        <table style="width:100%; border-collapse:collapse; text-align:left;">
                            <thead style="background:#f3f4f6;">
                                <tr>
                                    <th style="padding:10px 16px; width:40px;"><input type="checkbox" id="skyhshoso-dns-select-all" checked></th>
                                    <th style="padding:10px 16px; font-weight:600; color:#4b5563; font-size:12px;">Type</th>
                                    <th style="padding:10px 16px; font-weight:600; color:#4b5563; font-size:12px;">Name</th>
                                    <th style="padding:10px 16px; font-weight:600; color:#4b5563; font-size:12px;">Value</th>
                                </tr>
                            </thead>
                            <tbody id="skyhshoso-dns-records-tbody">
        `;
        
        if (validRecords.length === 0) {
            html += `<tr><td colspan="4" style="padding:16px; text-align:center; color:#6b7280;">No external records found.</td></tr>`;
        } else {
            validRecords.forEach(function(r, index) {
                var val = r.ip || r.target || r.txt || '';
                if (r.type === 'MX') val = (r.pri || 0) + ' ' + val;
                
                var rowBg = r.selected ? '' : (r.isAlreadyImported ? 'background:#f0fdf4;' : 'background:#fef2f2;');
                var checkboxState = r.selected ? 'checked' : '';
                
                var titleText = '';
                var disabledState = '';
                var badgeHtml = '';
                
                if (r.isRootA) {
                    titleText = 'Root A record excluded to point to local server';
                    disabledState = 'disabled';
                } else if (r.isAlreadyImported) {
                    titleText = 'Already exists in cPanel';
                    badgeHtml = '<span style="background:#dcfce7; color:#166534; padding:2px 6px; border-radius:12px; font-size:10px; font-weight:600; margin-left:8px;">Exists</span>';
                }
                
                html += `<tr style="border-top:1px solid #e5e7eb; ${rowBg}" title="${titleText}">
                    <td style="padding:10px 16px;"><input type="checkbox" class="skyhshoso-dns-record-cb" data-index="${index}" ${checkboxState} ${disabledState}></td>
                    <td style="padding:10px 16px; font-weight:500; font-size:13px; color:#374151;">${escapeHtml(r.type)}${badgeHtml}</td>
                    <td style="padding:10px 16px; font-size:13px; color:#4b5563;">${escapeHtml(r.host)}</td>
                    <td style="padding:10px 16px; font-size:13px; color:#4b5563; word-break:break-all;">${escapeHtml(val)}</td>
                </tr>`;
            });
        }
        
        html += `           </tbody>
                        </table>
                    </div>
                    
                    <div style="display:flex; justify-content:flex-end; gap:12px;">
                        <button class="skyhshoso-modal-close-btn" style="background:none; border:1px solid #d1d5db; border-radius:6px; padding:8px 16px; font-size:14px; cursor:pointer; color:#374151;">Cancel</button>
                        <button id="skyhshoso-execute-dns-action" class="skyhshoso-button skyhshoso-button-primary" style="background-color:#2563eb !important; color:#ffffff !important; border:none !important; border-radius:6px !important; padding:8px 16px !important; font-size:14px !important; cursor:pointer !important;">${isAddingDomain ? 'Add Domain & Import DNS' : 'Import DNS'}</button>
                    </div>
                </div>
            </div>
        `;
        
        modal.innerHTML = html;
        modal.style.display = 'flex';
        
        // Checkbox events
        var selectAll = modal.querySelector('#skyhshoso-dns-select-all');
        var rowCbs = modal.querySelectorAll('.skyhshoso-dns-record-cb');
        if (selectAll) {
            selectAll.addEventListener('change', function() {
                var isChecked = this.checked;
                rowCbs.forEach(function(cb) {
                    if (!cb.disabled) {
                        cb.checked = isChecked;
                        cb.closest('tr').style.background = isChecked ? '' : '#fef2f2';
                    }
                });
            });
        }
        
        rowCbs.forEach(function(cb) {
            cb.addEventListener('change', function() {
                this.closest('tr').style.background = this.checked ? '' : '#fef2f2';
            });
        });
        
        // Close events
        modal.querySelectorAll('.skyhshoso-modal-close, .skyhshoso-modal-close-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                modal.style.display = 'none';
            });
        });
        
        // Execute Action
        var execBtn = document.getElementById('skyhshoso-execute-dns-action');
        execBtn.addEventListener('click', function() {
            var selectedRecords = [];
            rowCbs.forEach(function(cb) {
                if (cb.checked) {
                    selectedRecords.push(validRecords[parseInt(cb.getAttribute('data-index'))]);
                }
            });
            
            execBtn.disabled = true;
            execBtn.textContent = 'Processing...';
            
            if (isAddingDomain) {
                // Add domain first, then import DNS
                var fdAdd = new FormData();
                fdAdd.append('action', 'skyhshoso_cpanel_add_domain_manager');
                fdAdd.append('hosting_id', hostingId);
                fdAdd.append('domain', domain);
                fdAdd.append('type', addType);
                fdAdd.append('nonce', nonce);
                
                fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fdAdd) })
                .then(r => r.json())
                .then(d => {
                    if (d.success) {
                        if (selectedRecords.length > 0) {
                            execBtn.textContent = 'Importing DNS...';
                            importDnsRecords(hostingId, nonce, domain, selectedRecords, function(res) {
                                modal.style.display = 'none';
                                showToast('Domain added and DNS imported successfully.', false);
                                openDomainManager(hostingId, nonce); // Refresh
                            });
                        } else {
                            modal.style.display = 'none';
                            showToast('Domain added successfully.', false);
                            openDomainManager(hostingId, nonce); // Refresh
                        }
                    } else {
                        execBtn.disabled = false;
                        execBtn.textContent = 'Add Domain & Import DNS';
                        showToast('Error adding domain: ' + d.data.message, true);
                    }
                })
                .catch(e => {
                    execBtn.disabled = false;
                    execBtn.textContent = 'Add Domain & Import DNS';
                    showToast('Connection error adding domain.', true);
                });
                
            } else {
                // Just import DNS
                if (selectedRecords.length === 0) {
                    showToast('No records selected.', true);
                    execBtn.disabled = false;
                    execBtn.textContent = 'Import DNS';
                    return;
                }
                
                importDnsRecords(hostingId, nonce, domain, selectedRecords, function(res) {
                    modal.style.display = 'none';
                    if (res.success) {
                        showToast(res.data.message, false);
                    } else {
                        showToast('Error importing DNS: ' + res.data.message, true);
                    }
                });
            }
        });
    }
    
    function importDnsRecords(hostingId, nonce, domain, records, callback) {
        var fd = new FormData();
        fd.append('action', 'skyhshoso_cpanel_import_dns');
        fd.append('hosting_id', hostingId);
        fd.append('domain', domain);
        fd.append('records', JSON.stringify(records));
        fd.append('nonce', nonce);
        
        fetch(config.ajaxUrl, { method: 'POST', body: new URLSearchParams(fd) })
        .then(r => r.json())
        .then(d => {
            if (callback) callback(d);
        })
        .catch(e => {
            if (callback) callback({success: false, data: {message: 'Connection error.'}});
        });
    }

    /**
     * Main Entry Point - Unified initialization
     */

    /**
     * 15. WordPress Site Provisioning
     */
    function initWpSiteProvision() {
        var provisionBtn = document.getElementById('skyhshoso-wp-provision-btn');
        if (!provisionBtn) return;

        var wpProvisionNonce = typeof skyhshosoDashboard !== 'undefined' && skyhshosoDashboard.wpProvisionNonce ? skyhshosoDashboard.wpProvisionNonce : '';
        var resultEl = document.getElementById('skyhshoso-wp-provision-result');
        var domainInput = document.getElementById('skyhshoso-wp-domain-input');
        var formView = document.getElementById('skyhshoso-wp-provision-form');
        var loadingView = document.getElementById('skyhshoso-wp-loading');
        var loadIcon = document.getElementById('skyhshoso-wp-load-icon');
        var loadRing = document.getElementById('skyhshoso-wp-load-ring');
        var loadCheck = document.getElementById('skyhshoso-wp-load-check');
        var loadTitle = document.getElementById('skyhshoso-wp-load-title');
        var loadMsg = document.getElementById('skyhshoso-wp-load-msg');

        var steps = [
            {
                svg: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:26px;height:26px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" /></svg>',
                msg: 'Setting up your environment'
            },
            {
                svg: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:26px;height:26px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.58 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.58 4 8 4s8-1.79 8-4M4 7c0-2.21 3.58-4 8-4s8 1.79 8 4m0 5c0 2.21-3.58 4-8 4s-8-1.79-8-4" /></svg>',
                msg: 'Configuring the database'
            },
            {
                svg: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:26px;height:26px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>',
                msg: 'Downloading WordPress core'
            },
            {
                svg: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:26px;height:26px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" /></svg>',
                msg: 'Applying your settings'
            },
            {
                svg: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:26px;height:26px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>',
                msg: 'Almost done...'
            }
        ];

        provisionBtn.addEventListener('click', function() {
            var wpSiteId = this.getAttribute('data-id');
            var domain = domainInput ? domainInput.value.trim() : '';

            if (!domain) {
                if (resultEl) resultEl.innerHTML = '<p style="color:#d63638;font-size:13px;">Please enter a domain.</p>';
                return;
            }

            var adminUser = document.getElementById('skyhshoso-wp-admin-user-input');
            var adminEmail = document.getElementById('skyhshoso-wp-admin-email-input');
            var adminPass = document.getElementById('skyhshoso-wp-admin-pass-input');

            // Hide form, show loading
            if (formView) formView.style.display = 'none';
            if (loadingView) loadingView.style.display = 'flex';

            var stepIndex = 0;
            var stepInterval;

            function transitionStep(step) {
                var iconEl = loadIcon;
                var msgEl = loadMsg;
                if (!iconEl || !msgEl) return;
                iconEl.classList.add('skyhshoso-wp-fading');
                msgEl.style.opacity = '0';
                setTimeout(function() {
                    iconEl.innerHTML = step.svg;
                    msgEl.textContent = step.msg;
                    iconEl.classList.remove('skyhshoso-wp-fading');
                    msgEl.style.opacity = '1';
                }, 250);
            }

            stepInterval = setInterval(function() {
                stepIndex = (stepIndex + 1) % steps.length;
                transitionStep(steps[stepIndex]);
            }, 2800);

            function showSuccess() {
                clearInterval(stepInterval);
                if (loadIcon) {
                    loadIcon.classList.add('skyhshoso-wp-fading');
                    setTimeout(function() {
                        loadIcon.style.display = 'none';
                        if (loadRing) loadRing.style.borderColor = 'rgba(16,185,129,0.4)';
                        if (loadCheck) {
                            loadCheck.style.display = 'flex';
                            loadCheck.classList.remove('skyhshoso-wp-fading');
                        }
                        if (loadTitle) loadTitle.textContent = 'All done!';
                        if (loadMsg) {
                            loadMsg.textContent = 'Your WordPress site is ready';
                            loadMsg.style.opacity = '1';
                        }
                    }, 250);
                }
                setTimeout(function() { window.location.reload(); }, 3000);
            }

            function showError(msg) {
                clearInterval(stepInterval);
                if (loadIcon) {
                    loadIcon.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:26px;height:26px;color:#d63638;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>';
                    loadIcon.classList.remove('skyhshoso-wp-fading');
                }
                if (loadTitle) loadTitle.textContent = 'Installation failed';
                if (loadMsg) {
                    loadMsg.textContent = msg || 'An error occurred. Please try again.';
                    loadMsg.style.opacity = '1';
                    loadMsg.style.color = '#d63638';
                }
            }

            var pluginCheckboxes = document.querySelectorAll('.skyhshoso-wp-plugin:checked');
            var plugins = [];
            pluginCheckboxes.forEach(function(cb) { plugins.push(cb.value); });

            var params = 'action=skyhshoso_wp_provision&wp_site_id=' + encodeURIComponent(wpSiteId) + '&domain=' + encodeURIComponent(domain) + '&nonce=' + encodeURIComponent(wpProvisionNonce);
            if (plugins.length) {
                params += '&plugins=' + encodeURIComponent(plugins.join(','));
            }
            if (adminUser && adminUser.value.trim()) {
                params += '&admin_user=' + encodeURIComponent(adminUser.value.trim());
            }
            if (adminEmail && adminEmail.value.trim()) {
                params += '&admin_email=' + encodeURIComponent(adminEmail.value.trim());
            }
            if (adminPass && adminPass.value.trim()) {
                params += '&admin_pass=' + encodeURIComponent(adminPass.value.trim());
            }

            var xhr = new XMLHttpRequest();
            xhr.open('POST', config.ajaxUrl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function() {
                try {
                    var resp = JSON.parse(xhr.responseText);
                    if (resp.success) {
                        showSuccess();
                    } else {
                        showError(resp.data.message || 'Installation failed.');
                    }
                } catch(e) {
                    showError('Unexpected error. Please try again.');
                }
            };
            xhr.onerror = function() {
                showError('Network error. Please try again.');
            };
            xhr.send(params);
        });
    }

    function initWpPasswordToggle() {
        var toggleBtn = document.getElementById('skyhshoso-wp-pass-toggle');
        var passDisplay = document.getElementById('skyhshoso-wp-pass-display');
        var copyBtn = document.getElementById('skyhshoso-wp-pass-copy');
        if (!toggleBtn || !passDisplay) return;

        toggleBtn.addEventListener('click', function() {
            var pass = this.getAttribute('data-pass');
            var visible = this.getAttribute('data-visible') === '1';
            if (visible) {
                passDisplay.innerHTML = '&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;';
                this.setAttribute('data-visible', '0');
            } else {
                passDisplay.textContent = pass;
                this.setAttribute('data-visible', '1');
            }
        });

        if (copyBtn) {
            copyBtn.addEventListener('click', function() {
                var pass = this.getAttribute('data-pass');
                if (!pass) return;
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(pass).then(function() { showCopied(copyBtn); });
                } else {
                    var ta = document.createElement('textarea');
                    ta.value = pass;
                    ta.style.position = 'fixed';
                    ta.style.left = '-9999px';
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); showCopied(copyBtn); } catch(e) {}
                    document.body.removeChild(ta);
                }
            });
        }

        function showCopied(btn) {
            var orig = btn.innerHTML;
            btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:14px;height:14px;vertical-align:middle;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>';
            setTimeout(function() { btn.innerHTML = orig; }, 1500);
        }
    }

    function init() {
        initRedirect();
        initSearchInputs();
        initCPanelLogin();
        initCollaborators();
        initSubscriptionSwitcher();
        initDashboardStats();
        initCpanelDashboard();
        initWpSiteProvision();
        initWpPasswordToggle();
        // Initialize Hosting Pagination (server-side AJAX)
        setupPagination({
            paginationContainerId: 'skyhshoso-hosting-pagination',
            tbodyId: 'skyhshoso-hosting-tbody',
            searchInputId: 'skyhshoso-hosting-search',
            noResultsId: 'skyhshoso-hosting-no-results',
            tableId: 'skyhshoso-hosting-table',
            ajaxAction: 'skyhshoso_get_hosting_page'
        });

        // Initialize Domain Pagination (server-side AJAX)
        setupPagination({
            paginationContainerId: 'skyhshoso-domain-pagination',
            tbodyId: 'skyhshoso-domain-tbody',
            searchInputId: 'skyhshoso-domain-search',
            noResultsId: 'skyhshoso-domain-no-results',
            tableId: 'skyhshoso-domain-table',
            ajaxAction: 'skyhshoso_get_domain_page'
        });

        // Initialize WP Site Pagination (server-side AJAX)
        if (document.getElementById('skyhshoso-wp-site-pagination')) {
            setupPagination({
                paginationContainerId: 'skyhshoso-wp-site-pagination',
                tbodyId: 'skyhshoso-wp-site-tbody',
                tableId: 'skyhshoso-wp-site-table',
                ajaxAction: 'skyhshoso_get_wp_site_page'
            });
        }
        initPeriodToggle();
        initAddDomainForm();
    }

    // Execute
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
