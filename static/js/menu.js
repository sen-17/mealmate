document.addEventListener('DOMContentLoaded', () => {
  const dailyPanel = document.getElementById('daily-panel');
  const weeklyPanel = document.getElementById('weekly-panel');
  const weeklySelector = document.getElementById('weekly-selector');
  const btnDaily = document.getElementById('btn-mode-daily');
  const btnWeekly = document.getElementById('btn-mode-weekly');
  const panelTitle = document.getElementById('menu-panel-title');
  const panelSubtitle = document.getElementById('menu-panel-subtitle');
  const panelDate = document.getElementById('menu-panel-date');
  const daySelect = document.getElementById('weekly-day-select');

  if (!dailyPanel || !weeklyPanel || !weeklySelector || !btnDaily || !btnWeekly) {
    return;
  }

  const dayPills = Array.from(document.querySelectorAll('[data-weekly-day]'));
  const dayPanels = Array.from(document.querySelectorAll('[data-day-panel]'));
  let activeDay = '';

  function setMode(mode) {
    const isWeekly = mode === 'weekly';

    dailyPanel.hidden = isWeekly;
    weeklyPanel.hidden = !isWeekly;
    weeklySelector.hidden = !isWeekly;

    btnDaily.classList.toggle('active', !isWeekly);
    btnWeekly.classList.toggle('active', isWeekly);
    btnDaily.setAttribute('aria-pressed', String(!isWeekly));
    btnWeekly.setAttribute('aria-pressed', String(isWeekly));

    if (isWeekly) {
      showDay(activeDay);
    } else {
      panelTitle.textContent = 'Menu Hari Ini';
      panelSubtitle.textContent = 'Menu yang tersedia untuk hari ini';
      panelDate.textContent = dailyPanel.dataset.dateLabel || '';
    }
  }

  function showDay(day) {
    if (!day || !dayPanels.some((panel) => panel.dataset.dayPanel === day)) {
      return;
    }

    activeDay = day;

    dayPanels.forEach((panel) => {
      panel.hidden = panel.dataset.dayPanel !== day;
    });

    dayPills.forEach((pill) => {
      pill.classList.toggle('active', pill.dataset.weeklyDay === day);
    });

    if (daySelect) {
      daySelect.value = day;
    }

    const panel = dayPanels.find((item) => item.dataset.dayPanel === day);
    panelTitle.textContent = `Menu Hari ${day}`;
    panelSubtitle.textContent = `Menu yang tersedia untuk hari ${day}`;
    panelDate.textContent = panel.dataset.dateLabel || '';
  }

  btnDaily.addEventListener('click', () => setMode('daily'));
  btnWeekly.addEventListener('click', () => setMode('weekly'));

  dayPills.forEach((pill) => {
    pill.addEventListener('click', () => showDay(pill.dataset.weeklyDay));
  });

  if (daySelect) {
    daySelect.addEventListener('change', () => showDay(daySelect.value));
  }

  const params = new URLSearchParams(window.location.search);
  const requestedDay = params.get('hari');
  const todayPanel = dayPanels.find((panel) => !panel.hidden) || dayPanels[0];
  activeDay = requestedDay || (todayPanel ? todayPanel.dataset.dayPanel : '');

  setMode(params.get('mode') === 'weekly' ? 'weekly' : 'daily');
});
