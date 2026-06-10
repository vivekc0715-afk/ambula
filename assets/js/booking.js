// ============================================================
// Ambula Health — Booking Flow JavaScript
// ============================================================

'use strict';

const BookingApp = (() => {
  let selectedSlotId   = null;
  let selectedSlotTime = null;
  let selectedDate     = null;
  let doctorId         = null;

  function init() {
    doctorId = document.getElementById('doctorId')?.value;
    if (!doctorId) return;

    // Date buttons
    document.querySelectorAll('.date-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.date-btn').forEach(b => b.classList.remove('selected'));
        btn.classList.add('selected');
        selectedDate = btn.dataset.date;
        selectedSlotId = null;
        selectedSlotTime = null;
        loadSlots(doctorId, selectedDate);
        setStep(2);
      });
    });
  }

  async function loadSlots(docId, date) {
    const container = document.getElementById('slotContainer');
    if (!container) return;

    container.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary"></div><p class="text-muted mt-2">Loading slots...</p></div>';

    try {
      const res  = await fetch(`${window.APP_URL}/api/get_slots.php?doctor_id=${docId}&date=${date}`);
      const data = await res.json();

      if (!data.success || !data.slots.length) {
        container.innerHTML = '<p class="text-muted text-center py-4">😔 No available slots for this date.</p>';
        return;
      }

      const grid = document.createElement('div');
      grid.className = 'slot-grid';

      data.slots.forEach(slot => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'slot-btn' + (slot.booked ? ' booked' : '');
        btn.textContent = formatTime12h(slot.slot_time);
        btn.dataset.slotId   = slot.id;
        btn.dataset.slotTime = slot.slot_time;
        if (!slot.booked) {
          btn.addEventListener('click', () => selectSlot(btn, slot));
        }
        grid.appendChild(btn);
      });

      container.innerHTML = '';
      container.appendChild(grid);
    } catch (err) {
      container.innerHTML = '<p class="text-danger text-center py-4">Failed to load slots. Please try again.</p>';
    }
  }

  function selectSlot(btn, slot) {
    document.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('selected'));
    btn.classList.add('selected');
    selectedSlotId   = slot.id;
    selectedSlotTime = slot.slot_time;
    document.getElementById('selectedSlotId').value   = slot.id;
    document.getElementById('selectedSlotTime').value = slot.slot_time;
    document.getElementById('selectedDate').value     = selectedDate;

    // Update summary
    const summary = document.getElementById('bookingSummary');
    if (summary) {
      summary.querySelector('#summaryDate').textContent = formatDate(selectedDate);
      summary.querySelector('#summaryTime').textContent = formatTime12h(slot.slot_time);
      summary.classList.remove('d-none');
    }

    setStep(3);
  }

  function setStep(step) {
    document.querySelectorAll('.step').forEach((el, i) => {
      el.classList.remove('active', 'done');
      if (i + 1 < step) el.classList.add('done');
      if (i + 1 === step) el.classList.add('active');
    });
  }

  function formatTime12h(time) {
    const [h, m] = time.split(':');
    const hour = parseInt(h, 10);
    const ampm = hour >= 12 ? 'PM' : 'AM';
    const h12  = hour % 12 || 12;
    return `${h12}:${m} ${ampm}`;
  }

  function formatDate(dateStr) {
    const d = new Date(dateStr + 'T00:00:00');
    return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
  }

  return { init, loadSlots };
})();

document.addEventListener('DOMContentLoaded', BookingApp.init);

// ── Queue status auto-refresh ────────────────────────────────
(function () {
  const queueEl = document.getElementById('queueStatus');
  if (!queueEl) return;
  const apptId  = queueEl.dataset.appointmentId;
  if (!apptId) return;

  async function refreshQueue() {
    try {
      const res  = await fetch(`${window.APP_URL}/api/queue_status.php?appointment_id=${apptId}`);
      const data = await res.json();
      if (data.success) {
        const badge = document.getElementById('queueNumber');
        const ahead = document.getElementById('patientsAhead');
        if (badge) badge.textContent = data.queue_number;
        if (ahead) ahead.textContent = data.patients_ahead;
      }
    } catch {}
  }

  // Refresh every 30 seconds
  setInterval(refreshQueue, 30000);
})();
