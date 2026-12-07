document.addEventListener('DOMContentLoaded', () => {
    const startDateInput = document.getElementById('checkoutStartDate');
    const slotSelect = document.getElementById('checkoutSlot');
    const availabilityBox = document.getElementById('slotAvailabilityBox');
    const checkoutForm = document.getElementById('checkoutForm');
    const submitBtn = checkoutForm ? checkoutForm.querySelector('button[type="submit"]') : null;
    const endDateDisplay = document.getElementById('calculatedEndDateDisplay');
    const weekendWarning = document.getElementById('weekendWarningText');
    const addressInput = document.getElementById('checkoutAddress');
    const addressCounter = document.getElementById('addressCharCounter');

    const monthsIndo = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];

    let currentAvailability = {};
    if (availabilityBox && availabilityBox.dataset.initialAvailability) {
        try {
            currentAvailability = JSON.parse(availabilityBox.dataset.initialAvailability) || {};
        } catch (e) {
            currentAvailability = {};
        }
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str || '';
        return div.innerHTML;
    }

    function updateSlotOptionLabels(slotsMap) {
        if (!slotSelect) return;
        const options = Array.from(slotSelect.options);
        options.forEach((opt) => {
            const base = opt.dataset.baseLabel || opt.textContent;
            const info = slotsMap ? slotsMap[opt.value] : null;
            if (!info) {
                opt.textContent = base;
                opt.disabled = false;
                return;
            }
            const isAvailable = Boolean(info.available && info.min_remaining > 0);
            opt.textContent = isAvailable
                ? `${base} - Sisa ${info.min_remaining} porsi`
                : `${base} - Penuh (0 porsi)`;
            opt.disabled = !isAvailable;
        });

        const currentOpt = slotSelect.options[slotSelect.selectedIndex];
        if (!currentOpt || currentOpt.disabled) {
            const firstAvailable = options.find((opt) => !opt.disabled);
            if (firstAvailable) {
                slotSelect.value = firstAvailable.value;
            } else {
                slotSelect.selectedIndex = -1;
            }
        }
    }

    function renderSelectedSlotAvailability() {
        if (!availabilityBox || !slotSelect) return;
        const keys = Object.keys(currentAvailability || {});
        if (keys.length > 0) {
            const anyAvailable = keys.some((k) => currentAvailability[k] && currentAvailability[k].available);
            if (!anyAvailable) {
                availabilityBox.className = 'checkout-quota-box is-full mt-2';
                availabilityBox.innerHTML =
                    `<i class="bi bi-exclamation-circle-fill flex-shrink-0"></i>` +
                    `<div><strong>Semua Slot Penuh</strong> &middot; Kuota Pagi, Siang, dan Malam sudah penuh pada rentang tanggal ini. Silakan pilih tanggal mulai lain.</div>`;
                if (submitBtn) submitBtn.disabled = true;
                return;
            }
        }

        const selectedSlot = slotSelect.value;
        const info = currentAvailability[selectedSlot];

        if (!info) {
            availabilityBox.className = 'checkout-quota-box mt-2 d-none';
            availabilityBox.innerHTML = '';
            if (submitBtn) submitBtn.disabled = false;
            return;
        }

        if (!info.available) {
            availabilityBox.className = 'checkout-quota-box is-full mt-2';
            availabilityBox.innerHTML =
                `<i class="bi bi-exclamation-circle-fill flex-shrink-0"></i>` +
                `<div><strong>Kuota Penuh</strong> &middot; ${escapeHtml(info.message)}</div>`;
            if (submitBtn) submitBtn.disabled = true;
            return;
        }

        const isLow = info.min_remaining <= 5;
        availabilityBox.className = `checkout-quota-box ${isLow ? 'is-low' : 'is-available'} mt-2`;
        const statusTitle = isLow ? 'Kuota Terbatas' : 'Kuota Tersedia';
        availabilityBox.innerHTML =
            `<div><strong>${statusTitle}</strong> &middot; Tersisa minimal <strong>${info.min_remaining} dari ${info.max_portions} porsi</strong> di seluruh periode langganan slot ${escapeHtml(selectedSlot)}.</div>`;
        if (submitBtn) submitBtn.disabled = false;
    }

    let availabilityReqId = 0;
    let lastFetchedDate = startDateInput ? startDateInput.value : '';
    function fetchSlotAvailability(dateVal) {
        if (!startDateInput || !availabilityBox) return;
        const pkgId = startDateInput.dataset.packageId;
        if (!pkgId || !dateVal || dateVal === lastFetchedDate) return;

        lastFetchedDate = dateVal;
        const reqId = ++availabilityReqId;
        availabilityBox.className = 'checkout-quota-box is-available mt-2';
        availabilityBox.innerHTML =
            `<i class="bi bi-arrow-repeat flex-shrink-0"></i>` +
            `<div>Memeriksa ketersediaan kuota untuk rentang tanggal yang dipilih...</div>`;

        fetch(`index.php?page=checkout&package_id=${encodeURIComponent(pkgId)}&check_availability=1&start_date=${encodeURIComponent(dateVal)}`)
            .then((res) => res.json())
            .then((data) => {
                if (reqId !== availabilityReqId) return;
                if (data && data.ok && data.slots) {
                    currentAvailability = data.slots;
                    updateSlotOptionLabels(currentAvailability);
                    renderSelectedSlotAvailability();
                } else {
                    currentAvailability = {};
                    updateSlotOptionLabels(null);
                    renderSelectedSlotAvailability();
                }
            })
            .catch(() => {
                if (reqId !== availabilityReqId) return;
                lastFetchedDate = '';
            });
    }

    function calculateEndDate(startDateStr, durationDays, applicableDays) {
        const parts = startDateStr.split('-').map(Number);
        if (parts.length !== 3 || !parts[0] || !parts[1] || !parts[2]) {
            return null;
        }

        const current = new Date(parts[0], parts[1] - 1, parts[2]);
        let remaining = Math.max(1, durationDays);
        const weekdaysOnly = (applicableDays === 'Senin-Jumat');

        while (true) {
            const dayOfWeek = current.getDay();
            const isWeekday = (dayOfWeek >= 1 && dayOfWeek <= 5);

            if (!weekdaysOnly || isWeekday) {
                remaining--;
                if (remaining <= 0) {
                    break;
                }
            }
            current.setDate(current.getDate() + 1);
        }

        const day = String(current.getDate()).padStart(2, '0');
        const month = monthsIndo[current.getMonth()] || '';
        const year = current.getFullYear();
        return `${day} ${month} ${year}`;
    }

    if (startDateInput && endDateDisplay) {
        const durationDays = parseInt(startDateInput.dataset.durationDays || '1', 10);
        const applicableDays = startDateInput.dataset.applicableDays || 'Senin-Minggu';

        const updateEndDate = () => {
            const val = startDateInput.value;
            if (!val) {
                return;
            }

            const parts = val.split('-').map(Number);
            const picked = new Date(parts[0], parts[1] - 1, parts[2]);
            const dayOfWeek = picked.getDay();
            const isWeekend = (dayOfWeek === 0 || dayOfWeek === 6);

            if (weekendWarning) {
                weekendWarning.classList.toggle('d-none', !(applicableDays === 'Senin-Jumat' && isWeekend));
            }

            const formatted = calculateEndDate(val, durationDays, applicableDays);
            if (formatted) {
                endDateDisplay.textContent = formatted;
            }

            if (!(applicableDays === 'Senin-Jumat' && isWeekend)) {
                fetchSlotAvailability(val);
            } else {
                lastFetchedDate = '';
                currentAvailability = {};
                updateSlotOptionLabels(null);
                renderSelectedSlotAvailability();
            }
        };

        startDateInput.addEventListener('change', updateEndDate);
        startDateInput.addEventListener('input', updateEndDate);
    }

    if (slotSelect) {
        slotSelect.addEventListener('change', renderSelectedSlotAvailability);
        if (Object.keys(currentAvailability || {}).length > 0) {
            updateSlotOptionLabels(currentAvailability);
        }
        renderSelectedSlotAvailability();
    }

    if (addressInput && addressCounter) {
        const updateCharCount = () => {
            const len = addressInput.value.length;
            addressCounter.textContent = `${len}/500`;
        };
        addressInput.addEventListener('input', updateCharCount);
        updateCharCount();
    }
});
