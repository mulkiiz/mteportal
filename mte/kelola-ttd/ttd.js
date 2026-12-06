(function () {
    'use strict';

    // 1. Copy button support (Invoker Commands + click fallback + legacyCopy fallback)
    var copyTimers = new WeakMap();
    var lastCopyMessage = '';

    function legacyCopy(text) {
        var previousFocus = document.activeElement;
        var field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.style.cssText = 'position:fixed;inset-block-start:0;opacity:0';
        document.body.appendChild(field);
        field.select();
        try {
            return document.execCommand('copy');
        } finally {
            field.remove();
            if (previousFocus && typeof previousFocus.focus === 'function') {
                previousFocus.focus({ preventScroll: true });
            }
        }
    }

    function reportCopy(button, ok) {
        var tip = button.nextElementSibling;
        clearTimeout(copyTimers.get(button));
        button.removeAttribute('data-copied');
        button.removeAttribute('data-failed');
        var message = ok ? 'Tersalin' : 'Gagal menyalin';
        if (message === lastCopyMessage) {
            message += '\u00A0';
        }
        lastCopyMessage = message;
        if (tip) {
            tip.textContent = '';
        }
        void button.offsetWidth;
        button.setAttribute(ok ? 'data-copied' : 'data-failed', '');
        if (tip) {
            requestAnimationFrame(function () {
                tip.textContent = message;
            });
        }
        copyTimers.set(button, setTimeout(function () {
            button.removeAttribute('data-copied');
            button.removeAttribute('data-failed');
            if (tip) {
                tip.textContent = '';
            }
        }, 2000));
    }

    async function performCopy(button, target) {
        if (!target) return;
        var text = target.matches('input, textarea') ? target.value.trim() : (target.getAttribute('data-copy-text') || target.innerText || '').trim();
        if (!text) return;
        try {
            await navigator.clipboard.writeText(text);
            reportCopy(button, true);
        } catch (err) {
            if (legacyCopy(text)) {
                reportCopy(button, true);
            } else {
                reportCopy(button, false);
            }
        }
    }

    if ('CommandEvent' in window) {
        document.addEventListener('command', function (event) {
            if (event.command && event.command.indexOf('--copy') === 0) {
                performCopy(event.source, event.target);
            }
        }, true);
    } else {
        document.addEventListener('click', function (event) {
            if (event.defaultPrevented) return;
            var btn = event.target.closest('button[command^="--copy"]');
            if (!btn) return;
            var target = document.getElementById(btn.getAttribute('commandfor'));
            if (target) {
                performCopy(btn, target);
            }
        });
    }

    // Light dismiss fallback for <dialog closedby="any">
    if (typeof HTMLDialogElement !== 'undefined' && !('closedBy' in HTMLDialogElement.prototype)) {
        var isOutside = function (e, dialog) {
            var r = dialog.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };
        document.querySelectorAll('dialog[closedby="any"]').forEach(function (dialog) {
            var pressedOutside = false;
            dialog.addEventListener('pointerdown', function (e) { pressedOutside = isOutside(e, dialog); });
            dialog.addEventListener('pointerup', function (e) {
                if (pressedOutside && isOutside(e, dialog)) dialog.close();
            });
        });
    }

    document.addEventListener('click', function (event) {
        var openModalBtn = event.target.closest('[data-open-dialog]');
        if (openModalBtn) {
            var dlg = document.getElementById(openModalBtn.getAttribute('data-open-dialog'));
            if (dlg && typeof dlg.showModal === 'function') {
                dlg.showModal();
            }
        }
        var closeModalBtn = event.target.closest('[data-close-dialog]');
        if (closeModalBtn) {
            var parentDlg = closeModalBtn.closest('dialog');
            if (parentDlg) parentDlg.close();
        }
    });

    // 2. Dynamic Signer Sequence Builder on view=form
    var container = document.getElementById('ttd-alur-container');
    var rowTemplate = document.getElementById('ttd-alur-template');
    var statusLive = document.getElementById('ttd-reorder-status');
    var pejabatDataEl = document.getElementById('ttd-pejabat-json');
    var pejabatMap = {};
    var pejabatList = [];

    if (pejabatDataEl) {
        try {
            pejabatList = JSON.parse(pejabatDataEl.textContent || '[]');
            pejabatList.forEach(function (p) {
                pejabatMap[String(p.id)] = p;
            });
        } catch (e) {
            pejabatList = [];
        }
    }

    function reorderNodes(parent, orderedNodes) {
        var canMoveBefore = Object.prototype.hasOwnProperty.call(Element.prototype, 'moveBefore');
        orderedNodes.forEach(function (node) {
            if (canMoveBefore) {
                parent.moveBefore(node, null);
            } else {
                parent.appendChild(node);
            }
        });
    }

    function refreshSequenceNumbers() {
        if (!container) return;
        var rows = Array.prototype.slice.call(container.querySelectorAll('.ttd-alur-row'));
        rows.forEach(function (row, idx) {
            var badge = row.querySelector('.ttd-step-num');
            if (badge) badge.textContent = String(idx + 1);

            row.querySelectorAll('[data-field]').forEach(function (input) {
                var field = input.getAttribute('data-field');
                input.name = 'alur[' + idx + '][' + field + ']';
            });

            var upBtn = row.querySelector('[data-move="up"]');
            var downBtn = row.querySelector('[data-move="down"]');
            var delBtn = row.querySelector('[data-remove-row]');
            if (upBtn) upBtn.disabled = idx === 0;
            if (downBtn) downBtn.disabled = idx === rows.length - 1;
            if (delBtn) delBtn.disabled = rows.length <= 1;
        });
    }

    function moveRow(row, dir) {
        var rows = Array.prototype.slice.call(container.querySelectorAll('.ttd-alur-row'));
        var idx = rows.indexOf(row);
        var targetIdx = idx + dir;
        if (idx < 0 || targetIdx < 0 || targetIdx >= rows.length) return;

        var temp = rows[idx];
        rows[idx] = rows[targetIdx];
        rows[targetIdx] = temp;

        var applyMove = function () {
            reorderNodes(container, rows);
            refreshSequenceNumbers();
        };

        if (container.startViewTransition) {
            container.startViewTransition(applyMove);
        } else if (document.startViewTransition) {
            document.startViewTransition(applyMove);
        } else {
            applyMove();
        }

        if (statusLive) {
            var namaInput = row.querySelector('[data-field="nama"]');
            var label = (namaInput && namaInput.value) ? namaInput.value : 'Penandatangan';
            statusLive.textContent = label + ' dipindahkan ke urutan ' + (targetIdx + 1) + ' dari ' + rows.length;
        }
    }

    function setJabatanSelect(row, jabatanText) {
        var jabSel = row.querySelector('[data-field="jabatan"]');
        var jabCustom = row.querySelector('[data-field="jabatan_custom"]');
        if (!jabSel) return;
        var val = (jabatanText || '').trim();
        if (!val) {
            if (jabCustom) {
                jabCustom.hidden = true;
                jabCustom.required = false;
            }
            return;
        }
        var matched = false;
        for (var i = 0; i < jabSel.options.length; i++) {
            if (jabSel.options[i].value === val) {
                jabSel.value = val;
                matched = true;
                break;
            }
        }
        if (matched) {
            if (jabCustom) {
                jabCustom.hidden = true;
                jabCustom.required = false;
                jabCustom.value = '';
            }
        } else {
            jabSel.value = '__lainnya__';
            if (jabCustom) {
                jabCustom.hidden = false;
                jabCustom.required = true;
                jabCustom.value = val;
            }
        }
    }

    function syncCustomJabatanVisibility(row) {
        var jabSel = row.querySelector('[data-field="jabatan"]');
        var jabCustom = row.querySelector('[data-field="jabatan_custom"]');
        if (!jabSel || !jabCustom) return;
        var isCustom = jabSel.value === '__lainnya__';
        jabCustom.hidden = !isCustom;
        jabCustom.required = isCustom;
        if (isCustom && !jabCustom.value) {
            jabCustom.focus();
        }
    }

    function addRow(prefill) {
        if (!container || !rowTemplate) return;
        var fragment = rowTemplate.content.cloneNode(true);
        var row = fragment.querySelector('.ttd-alur-row');
        if (prefill) {
            var sel = row.querySelector('[data-field="pejabat_id"]');
            var nam = row.querySelector('[data-field="nama"]');
            var nip = row.querySelector('[data-field="nip"]');
            var jns = row.querySelector('[data-field="jenis"]');
            if (sel && prefill.pejabat_id) sel.value = String(prefill.pejabat_id);
            if (prefill.jabatan) setJabatanSelect(row, prefill.jabatan);
            if (nam && prefill.nama !== undefined) nam.value = prefill.nama;
            if (nip && prefill.nip !== undefined) nip.value = prefill.nip;
            if (jns && prefill.jenis) jns.value = prefill.jenis;
        }
        container.appendChild(fragment);
        refreshSequenceNumbers();
    }

    function findPejabatByKeyword(keyword) {
        var kw = keyword.toLowerCase();
        for (var i = 0; i < pejabatList.length; i++) {
            var p = pejabatList[i];
            var hay = ((p.jabatan_default || '') + ' ' + (p.nama || '')).toLowerCase();
            if (hay.indexOf(kw) !== -1) return p;
        }
        return null;
    }

    if (container) {
        refreshSequenceNumbers();

        container.addEventListener('change', function (event) {
            var jabSel = event.target.closest('[data-field="jabatan"]');
            if (jabSel) {
                syncCustomJabatanVisibility(jabSel.closest('.ttd-alur-row'));
                return;
            }

            var sel = event.target.closest('[data-field="pejabat_id"]');
            if (!sel) return;
            var row = sel.closest('.ttd-alur-row');
            var chosen = pejabatMap[sel.value];
            if (row && chosen) {
                var nam = row.querySelector('[data-field="nama"]');
                var nip = row.querySelector('[data-field="nip"]');
                if (nam) nam.value = chosen.nama || '';
                if (nip) nip.value = chosen.nip || '';
                if (chosen.jabatan_default) {
                    setJabatanSelect(row, chosen.jabatan_default);
                }
            }
        });

        container.addEventListener('click', function (event) {
            var upBtn = event.target.closest('[data-move="up"]');
            if (upBtn) {
                moveRow(upBtn.closest('.ttd-alur-row'), -1);
                upBtn.focus();
                return;
            }
            var downBtn = event.target.closest('[data-move="down"]');
            if (downBtn) {
                moveRow(downBtn.closest('.ttd-alur-row'), 1);
                downBtn.focus();
                return;
            }
            var delBtn = event.target.closest('[data-remove-row]');
            if (delBtn) {
                var rows = container.querySelectorAll('.ttd-alur-row');
                if (rows.length > 1) {
                    delBtn.closest('.ttd-alur-row').remove();
                    refreshSequenceNumbers();
                }
            }
        });

        var addBtn = document.getElementById('ttd-add-step');
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                addRow(null);
            });
        }

        document.querySelectorAll('[data-preset]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var preset = btn.getAttribute('data-preset');
                var koorprodi = findPejabatByKeyword('koordinator program studi');
                var kajur = findPejabatByKeyword('ketua jurusan');
                var dekan = findPejabatByKeyword('dekan');
                var steps = [];

                if (preset === 'rps-2') {
                    steps = [
                        { jabatan: 'Dosen Pengampu', nama: '', nip: '', jenis: 'Tanda Tangan' },
                        koorprodi
                            ? { pejabat_id: koorprodi.id, jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: koorprodi.nama, nip: koorprodi.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: '', nip: '', jenis: 'Tanda Tangan' }
                    ];
                } else if (preset === 'rps-3') {
                    steps = [
                        { jabatan: 'Dosen Pengampu', nama: '', nip: '', jenis: 'Tanda Tangan' },
                        { jabatan: 'Dosen Pengampu', nama: '', nip: '', jenis: 'Tanda Tangan' },
                        koorprodi
                            ? { pejabat_id: koorprodi.id, jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: koorprodi.nama, nip: koorprodi.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: '', nip: '', jenis: 'Tanda Tangan' }
                    ];
                } else if (preset === 'prodi-kajur') {
                    steps = [
                        koorprodi
                            ? { pejabat_id: koorprodi.id, jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: koorprodi.nama, nip: koorprodi.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: '', nip: '', jenis: 'Tanda Tangan' },
                        kajur
                            ? { pejabat_id: kajur.id, jabatan: 'Ketua Jurusan Teknik Elektro', nama: kajur.nama, nip: kajur.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Ketua Jurusan Teknik Elektro', nama: '', nip: '', jenis: 'Tanda Tangan' }
                    ];
                } else if (preset === 'prodi-kajur-dekan') {
                    steps = [
                        koorprodi
                            ? { pejabat_id: koorprodi.id, jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: koorprodi.nama, nip: koorprodi.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: '', nip: '', jenis: 'Tanda Tangan' },
                        kajur
                            ? { pejabat_id: kajur.id, jabatan: 'Ketua Jurusan Teknik Elektro', nama: kajur.nama, nip: kajur.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Ketua Jurusan Teknik Elektro', nama: '', nip: '', jenis: 'Tanda Tangan' },
                        dekan
                            ? { pejabat_id: dekan.id, jabatan: 'Dekan Fakultas Teknik', nama: dekan.nama, nip: dekan.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Dekan Fakultas Teknik', nama: '', nip: '', jenis: 'Tanda Tangan' }
                    ];
                } else if (preset === 'dosen-prodi-kajur') {
                    steps = [
                        { jabatan: 'Dosen Pengampu', nama: '', nip: '', jenis: 'Tanda Tangan' },
                        koorprodi
                            ? { pejabat_id: koorprodi.id, jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: koorprodi.nama, nip: koorprodi.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Koordinator Program Studi S2 Teknik Elektro', nama: '', nip: '', jenis: 'Tanda Tangan' },
                        kajur
                            ? { pejabat_id: kajur.id, jabatan: 'Ketua Jurusan Teknik Elektro', nama: kajur.nama, nip: kajur.nip, jenis: 'Tanda Tangan' }
                            : { jabatan: 'Ketua Jurusan Teknik Elektro', nama: '', nip: '', jenis: 'Tanda Tangan' }
                    ];
                }

                if (steps.length) {
                    container.innerHTML = '';
                    steps.forEach(function (st) { addRow(st); });
                    if (statusLive) {
                        statusLive.textContent = 'Template urutan ' + steps.length + ' tahap berhasil diterapkan.';
                    }
                }
            });
        });
    }

    // Confirm dialogs for forms with data-confirm
    document.addEventListener('submit', function (event) {
        var msg = event.target.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            event.preventDefault();
        }
    });
})();
