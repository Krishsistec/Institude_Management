(function () {
    'use strict';

    const currencySymbol = window.IMS_CURRENCY || '₹';

    function formatMoney(amount) {
        const num = Number(amount) || 0;
        return currencySymbol + num.toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    // Mobile sidebar drawer
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const menuToggle = document.getElementById('menuToggle');

    function closeDrawer() {
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('open');
    }

    if (menuToggle && sidebar && backdrop) {
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            backdrop.classList.toggle('open');
        });
        backdrop.addEventListener('click', closeDrawer);
    }

    // Alert close buttons
    document.querySelectorAll('.alert-close').forEach((btn) => {
        btn.addEventListener('click', () => {
            const alertEl = btn.closest('.alert');
            if (alertEl) alertEl.remove();
        });
    });

    // Confirmation prompt helper
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('submit', (e) => {
            const msg = el.getAttribute('data-confirm');
            if (msg && !window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    // Modal open/close helpers
    function openModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) modal.classList.add('open');
    }

    function closeModal(modal) {
        if (modal) modal.classList.remove('open');
    }

    document.querySelectorAll('[data-modal-close]').forEach((btn) => {
        btn.addEventListener('click', () => closeModal(btn.closest('.modal-overlay')));
    });

    document.querySelectorAll('.modal-overlay').forEach((overlay) => {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) closeModal(overlay);
        });
    });

    // Course Edit Modal population
    document.querySelectorAll('[data-edit-course]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const payload = JSON.parse(btn.getAttribute('data-edit-course') || '{}');
            const setVal = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.value = val ?? '';
            };
            setVal('edit_course_id', payload.id);
            setVal('edit_course_code', payload.course_code);
            setVal('edit_course_name', payload.course_name);
            setVal('edit_duration_months', payload.duration_months);
            setVal('edit_fee_amount', payload.fee_amount);
            setVal('edit_status', payload.status);
            setVal('edit_description', payload.description);
            openModal('editCourseModal');
        });
    });

    // Student Edit Modal population
    document.querySelectorAll('[data-edit-student]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const s = JSON.parse(btn.getAttribute('data-edit-student') || '{}');
            const setVal = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.value = val ?? '';
            };
            setVal('edit_student_id', s.id);
            setVal('edit_enrollment_display', s.enrollment_no);
            setVal('edit_full_name', s.full_name);
            setVal('edit_guardian_name', s.guardian_name);
            setVal('edit_phone', s.phone);
            setVal('edit_email', s.email);
            setVal('edit_gender', s.gender);
            setVal('edit_dob', s.dob);
            setVal('edit_address', s.address);
            setVal('edit_course_id', s.course_id);
            setVal('edit_admission_date', s.admission_date);
            setVal('edit_course_fee', s.course_fee);
            setVal('edit_discount_amount', s.discount_amount);
            setVal('edit_status', s.status);
            openModal('editStudentModal');
        });
    });

    // Registration Page Live Fee Calculator
    const regCourseSelect = document.getElementById('reg_course_id');
    const regCourseFee = document.getElementById('reg_course_fee');
    const regDiscount = document.getElementById('reg_discount_amount');
    const regInitialPay = document.getElementById('reg_initial_payment');

    function updateRegSummary() {
        if (!regCourseFee || !regDiscount || !regInitialPay) return;
        const fee = Math.max(0, parseFloat(regCourseFee.value) || 0);
        const discount = Math.max(0, parseFloat(regDiscount.value) || 0);
        const net = Math.max(0, fee - discount);
        const initial = Math.max(0, parseFloat(regInitialPay.value) || 0);
        const due = Math.max(0, net - initial);

        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        };
        setTxt('calc_course_fee', formatMoney(fee));
        setTxt('calc_discount', formatMoney(discount));
        setTxt('calc_net_fee', formatMoney(net));
        setTxt('calc_initial_pay', formatMoney(initial));
        setTxt('calc_remaining_due', formatMoney(due));
    }

    if (regCourseSelect && regCourseFee) {
        regCourseSelect.addEventListener('change', () => {
            const opt = regCourseSelect.options[regCourseSelect.selectedIndex];
            const defaultFee = opt ? opt.getAttribute('data-fee') : '';
            if (defaultFee !== null && defaultFee !== '') {
                regCourseFee.value = parseFloat(defaultFee).toFixed(2);
            }
            updateRegSummary();
        });
        [regCourseFee, regDiscount, regInitialPay].forEach((el) => {
            if (el) el.addEventListener('input', updateRegSummary);
        });
        updateRegSummary();
    }

    // Fees Deposit Page: Live Student Lookup & Ledger Preview
    const feeStudentSelect = document.getElementById('fee_student_id');
    const feeStudentSearch = document.getElementById('fee_student_search');
    const feeAmountInput = document.getElementById('fee_amount_paid');
    const fillFullDueBtn = document.getElementById('fillFullDueBtn');
    const feePreviewContainer = document.getElementById('studentFeePreview');

    let currentDueBalance = 0;

    if (feeStudentSearch && feeStudentSelect) {
        const allOptions = Array.from(feeStudentSelect.options).map((opt) => ({
            value: opt.value,
            text: opt.text,
            searchText: opt.text.toLowerCase(),
        }));

        feeStudentSearch.addEventListener('input', () => {
            const q = feeStudentSearch.value.trim().toLowerCase();
            const currentVal = feeStudentSelect.value;
            feeStudentSelect.innerHTML = '';

            allOptions.forEach((item) => {
                if (item.value === '' || q === '' || item.searchText.includes(q)) {
                    const opt = document.createElement('option');
                    opt.value = item.value;
                    opt.textContent = item.text;
                    if (item.value === currentVal) opt.selected = true;
                    feeStudentSelect.appendChild(opt);
                }
            });
        });
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function loadStudentFeeInfo(studentId) {
        if (!feePreviewContainer) return;
        if (!studentId) {
            currentDueBalance = 0;
            feePreviewContainer.innerHTML =
                '<div class="empty-state">Select a student from the dropdown to load their live fee ledger and payment history from MySQL.</div>';
            if (fillFullDueBtn) fillFullDueBtn.disabled = true;
            return;
        }

        feePreviewContainer.innerHTML = '<div class="empty-state">Fetching student fee ledger...</div>';

        try {
            const res = await fetch('api/student-fee-info.php?id=' + encodeURIComponent(studentId));
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Could not load student record.');
            }

            const s = data.student;
            const payments = data.payments || [];
            currentDueBalance = Number(s.balance_due) || 0;

            if (feeAmountInput) {
                feeAmountInput.max = currentDueBalance > 0 ? currentDueBalance.toFixed(2) : '0';
                if (currentDueBalance <= 0) {
                    feeAmountInput.value = '';
                }
            }
            if (fillFullDueBtn) {
                fillFullDueBtn.disabled = currentDueBalance <= 0;
            }

            const dueBadgeClass = currentDueBalance <= 0.009 ? 'badge-success' : 'badge-danger';
            const dueBadgeLabel = currentDueBalance <= 0.009 ? 'Fully Paid' : 'Due: ' + formatMoney(currentDueBalance);

            let historyRows = '';
            if (payments.length === 0) {
                historyRows = '<tr><td colspan="6" class="empty-state">No fee deposits recorded yet for this student.</td></tr>';
            } else {
                historyRows = payments
                    .map(
                        (p) => `
                        <tr>
                            <td class="mono">${escapeHtml(p.receipt_no)}</td>
                            <td>${escapeHtml(p.payment_date_formatted)}</td>
                            <td><span class="badge badge-neutral">${escapeHtml(p.payment_mode)}</span></td>
                            <td class="mono">${escapeHtml(p.transaction_ref || '—')}</td>
                            <td class="num text-success"><strong>${formatMoney(p.amount_paid)}</strong></td>
                            <td>
                                <a href="receipt.php?id=${encodeURIComponent(p.id)}" target="_blank" class="btn btn-sm btn-outline">Receipt</a>
                            </td>
                        </tr>`
                    )
                    .join('');
            }

            feePreviewContainer.innerHTML = `
                <div class="card-header">
                    <div>
                        <h3 class="card-title">${escapeHtml(s.full_name)} <span class="mono muted">(${escapeHtml(s.enrollment_no)})</span></h3>
                        <p class="card-subtitle">${escapeHtml(s.course_code)} &middot; ${escapeHtml(s.course_name)} &middot; Phone: ${escapeHtml(s.phone)}</p>
                    </div>
                    <span class="badge ${dueBadgeClass}">${dueBadgeLabel}</span>
                </div>

                <div class="detail-grid" style="margin-bottom: 16px;">
                    <div class="summary-box" style="margin:0;">
                        <div class="detail-item-label">Net Payable Fee</div>
                        <div class="detail-item-value">${formatMoney(s.net_fee)}</div>
                        <div class="help-text">Course: ${formatMoney(s.course_fee)} | Disc: ${formatMoney(s.discount_amount)}</div>
                    </div>
                    <div class="summary-box" style="margin:0;">
                        <div class="detail-item-label">Total Deposited</div>
                        <div class="detail-item-value text-success">${formatMoney(s.total_paid)}</div>
                        <div class="help-text">${payments.length} receipt(s)</div>
                    </div>
                    <div class="summary-box" style="margin:0;">
                        <div class="detail-item-label">Pending Balance Due</div>
                        <div class="detail-item-value ${currentDueBalance > 0 ? 'text-danger' : 'text-success'}">${formatMoney(currentDueBalance)}</div>
                        <div class="help-text"><a href="student-details.php?id=${encodeURIComponent(s.id)}">Open Full Student Profile &rarr;</a></div>
                    </div>
                </div>

                <h4 style="margin: 14px 0 8px; font-size: 13.5px;">Payment History</h4>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Receipt No</th>
                                <th>Date</th>
                                <th>Mode</th>
                                <th>Reference</th>
                                <th class="num">Amount</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>${historyRows}</tbody>
                    </table>
                </div>
            `;
        } catch (err) {
            currentDueBalance = 0;
            feePreviewContainer.innerHTML =
                `<div class="alert alert-error"><span>${escapeHtml(err.message)}</span></div>`;
        }
    }

    if (feeStudentSelect) {
        feeStudentSelect.addEventListener('change', () => {
            loadStudentFeeInfo(feeStudentSelect.value);
        });
        if (feeStudentSelect.value) {
            loadStudentFeeInfo(feeStudentSelect.value);
        }
    }

    if (fillFullDueBtn && feeAmountInput) {
        fillFullDueBtn.addEventListener('click', () => {
            if (currentDueBalance > 0) {
                feeAmountInput.value = currentDueBalance.toFixed(2);
                feeAmountInput.focus();
            }
        });
    }
})();
