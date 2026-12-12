/**
 * WATTWISE - Client-side Interactivity, Live Validation & Chart.js Rendering
 */

document.addEventListener("DOMContentLoaded", () => {
    initSidebarNavigation();
    initMeterReadingPage();
    initApplianceTrackerPage();
    initBillCalculatorPage();
    initTipsFilter();
    initCharts();
});

function initSidebarNavigation() {
    const sidebar = document.getElementById("appSidebar");
    const overlay = document.getElementById("sidebarOverlay");
    const toggle = document.getElementById("menuToggle");

    if (!sidebar || !overlay || !toggle) return;

    const closeSidebar = () => {
        sidebar.classList.remove("open");
        overlay.classList.remove("active");
        toggle.setAttribute("aria-expanded", "false");
    };

    toggle.addEventListener("click", () => {
        const isOpen = sidebar.classList.toggle("open");
        overlay.classList.toggle("active", isOpen);
        toggle.setAttribute("aria-expanded", String(isOpen));
    });

    overlay.addEventListener("click", closeSidebar);

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            closeSidebar();
        }
    });
}

function initMeterReadingPage() {
    const form = document.getElementById("meterReadingForm");
    if (form) {
        const dateInput = document.getElementById("reading_date");
        const kwhInput = document.getElementById("meter_reading_kwh");
        const msgBox = document.getElementById("readingValidationMsg");
        const latestDate = form.dataset.latestDate || "";
        const latestKwh = form.dataset.latestKwh !== "" ? parseFloat(form.dataset.latestKwh) : null;

        const validateReading = () => {
            if (!msgBox || !dateInput || !kwhInput) return true;
            const enteredDate = dateInput.value;
            const enteredKwh = parseFloat(kwhInput.value);

            if (Number.isNaN(enteredKwh) || enteredKwh < 0) {
                msgBox.textContent = "Meter reading must be a non-negative number.";
                msgBox.hidden = false;
                return false;
            }

            if (latestKwh !== null && latestDate !== "" && enteredDate > latestDate && enteredKwh < latestKwh) {
                msgBox.textContent = `Reading (${enteredKwh.toFixed(2)} kWh) cannot be lower than your latest reading on ${latestDate} (${latestKwh.toFixed(2)} kWh).`;
                msgBox.hidden = false;
                return false;
            }

            msgBox.hidden = true;
            msgBox.textContent = "";
            return true;
        };

        kwhInput?.addEventListener("input", validateReading);
        dateInput?.addEventListener("change", validateReading);
        form.addEventListener("submit", (event) => {
            if (!validateReading()) {
                event.preventDefault();
            }
        });
    }

    // Edit Meter Reading Modal
    const modal = document.getElementById("editReadingModal");
    if (!modal) return;

    const closeBtn = document.getElementById("closeEditReadingModal");
    const cancelBtn = document.getElementById("cancelEditReadingModal");
    const editId = document.getElementById("edit_reading_id");
    const editDate = document.getElementById("edit_reading_date");
    const editKwh = document.getElementById("edit_meter_reading_kwh");
    const editNotes = document.getElementById("edit_notes");

    const closeModal = () => {
        modal.hidden = true;
        modal.setAttribute("aria-hidden", "true");
    };

    document.querySelectorAll(".edit-reading-btn").forEach((btn) => {
        btn.addEventListener("click", () => {
            editId.value = btn.dataset.id || "";
            editDate.value = btn.dataset.date || "";
            editKwh.value = btn.dataset.kwh || "";
            editNotes.value = btn.dataset.notes || "";
            modal.hidden = false;
            modal.setAttribute("aria-hidden", "false");
            editKwh.focus();
        });
    });

    closeBtn?.addEventListener("click", closeModal);
    cancelBtn?.addEventListener("click", closeModal);
    modal.addEventListener("click", (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });
}

function initApplianceTrackerPage() {
    const form = document.getElementById("applianceForm");
    if (!form) return;

    const presetSelect = document.getElementById("appliancePresetSelect");
    const recordIdInput = document.getElementById("app_record_id");
    const nameInput = document.getElementById("appliance_name");
    const catSelect = document.getElementById("category");
    const wattsInput = document.getElementById("power_watts");
    const hoursInput = document.getElementById("hours_per_day");
    const daysInput = document.getElementById("days_used");
    const dateInput = document.getElementById("recorded_date");
    const liveUnits = document.getElementById("liveApplianceUnits");
    const formTitle = document.getElementById("applianceFormTitle");
    const submitBtn = document.getElementById("applianceSubmitBtn");
    const resetBtn = document.getElementById("resetApplianceFormBtn");

    const updateLiveUnits = () => {
        const watts = parseFloat(wattsInput.value) || 0;
        const hours = parseFloat(hoursInput.value) || 0;
        const days = parseFloat(daysInput.value) || 0;
        const units = (watts * hours * days) / 1000;
        liveUnits.textContent = `${units.toFixed(2)} kWh`;
    };

    [wattsInput, hoursInput, daysInput].forEach((el) => {
        el?.addEventListener("input", updateLiveUnits);
    });

    presetSelect?.addEventListener("change", () => {
        if (!presetSelect.value) return;
        try {
            const preset = JSON.parse(presetSelect.value);
            nameInput.value = preset.name || "";
            catSelect.value = preset.category || "General";
            wattsInput.value = preset.watts || "";
            hoursInput.value = preset.hours || "";
            daysInput.value = preset.days || 30;
            updateLiveUnits();
        } catch (err) {
            console.error("Failed to parse preset", err);
        }
    });

    document.querySelectorAll(".edit-appliance-btn").forEach((btn) => {
        btn.addEventListener("click", () => {
            recordIdInput.value = btn.dataset.recordId || "";
            nameInput.value = btn.dataset.name || "";
            catSelect.value = btn.dataset.category || "General";
            wattsInput.value = btn.dataset.watts || "";
            hoursInput.value = btn.dataset.hours || "";
            daysInput.value = btn.dataset.days || "30";
            dateInput.value = btn.dataset.date || dateInput.value;

            formTitle.textContent = "Edit Appliance Usage";
            submitBtn.textContent = "Update Appliance Record";
            resetBtn.hidden = false;
            updateLiveUnits();
            form.scrollIntoView({ behavior: "smooth", block: "nearest" });
        });
    });

    resetBtn?.addEventListener("click", () => {
        recordIdInput.value = "";
        form.reset();
        formTitle.textContent = "Add Appliance Usage";
        submitBtn.textContent = "Save Appliance Record";
        resetBtn.hidden = true;
        updateLiveUnits();
    });

    updateLiveUnits();
}

let calculatorChartInstance = null;

function initBillCalculatorPage() {
    const unitsInput = document.getElementById("calc_units");
    const slabsScript = document.getElementById("activeTariffSlabs");
    if (!unitsInput || !slabsScript) return;

    let slabs = [];
    try {
        slabs = JSON.parse(slabsScript.textContent || "[]");
    } catch (e) {
        return;
    }

    const recalculateLive = () => {
        const totalUnits = Math.max(0, parseFloat(unitsInput.value) || 0);
        let remaining = totalUnits;
        let totalBill = 0;

        const tbody = document.querySelector("#slabBreakdownTable tbody");
        if (!tbody) return;

        const rows = [];
        const chartLabels = [];
        const chartCosts = [];

        slabs.forEach((slab) => {
            const min = parseInt(slab.min_units, 10);
            const max = slab.max_units !== null ? parseInt(slab.max_units, 10) : null;
            const rate = parseFloat(slab.rate_per_unit);

            let capacity = Infinity;
            let rangeLabel = `${min}+ units`;
            if (max !== null) {
                const start = min > 0 ? min - 1 : 0;
                capacity = Math.max(0, max - start);
                rangeLabel = `${min}–${max} units`;
            }

            const unitsInSlab = capacity === Infinity ? remaining : Math.min(remaining, capacity);
            const cost = Math.round(unitsInSlab * rate * 100) / 100;
            totalBill = Math.round((totalBill + cost) * 100) / 100;
            remaining = Math.max(0, remaining - unitsInSlab);

            chartLabels.push(slab.slab_name);
            chartCosts.push(cost);

            rows.push(`
                <tr>
                    <td><strong>${escapeHtml(slab.slab_name)}</strong></td>
                    <td>${escapeHtml(rangeLabel)}</td>
                    <td>₹${rate.toFixed(2)}</td>
                    <td>${unitsInSlab.toFixed(2)} kWh</td>
                    <td><strong>₹${cost.toFixed(2)}</strong></td>
                </tr>
            `);
        });

        tbody.innerHTML = rows.join("");

        const effectiveRate = totalUnits > 0 ? totalBill / totalUnits : 0;
        const summaryUnits = document.getElementById("calcSummaryUnits");
        const summaryRate = document.getElementById("calcSummaryRate");
        const summaryTotal = document.getElementById("calcSummaryTotal");
        const breakdownHeading = document.getElementById("breakdownUnitsHeading");
        const breakdownUnits = document.getElementById("breakdownTotalUnits");
        const breakdownCost = document.getElementById("breakdownTotalCost");
        const snapshotUnits = document.getElementById("snapshot_units");

        if (summaryUnits) summaryUnits.textContent = `${totalUnits.toFixed(2)} kWh`;
        if (summaryRate) summaryRate.textContent = `₹${effectiveRate.toFixed(2)} / kWh`;
        if (summaryTotal) summaryTotal.textContent = `₹${totalBill.toFixed(2)}`;
        if (breakdownHeading) breakdownHeading.textContent = `${totalUnits.toFixed(2)} kWh`;
        if (breakdownUnits) breakdownUnits.textContent = `${totalUnits.toFixed(2)} kWh`;
        if (breakdownCost) breakdownCost.textContent = `₹${totalBill.toFixed(2)}`;
        if (snapshotUnits) snapshotUnits.value = totalUnits.toFixed(2);

        if (calculatorChartInstance) {
            calculatorChartInstance.data.labels = chartLabels;
            calculatorChartInstance.data.datasets[0].data = chartCosts;
            calculatorChartInstance.update();
        }
    };

    unitsInput.addEventListener("input", recalculateLive);

    document.querySelectorAll(".quick-unit-btn").forEach((btn) => {
        btn.addEventListener("click", () => {
            unitsInput.value = btn.dataset.units || "0";
            recalculateLive();
        });
    });
}

function initTipsFilter() {
    const filterContainer = document.getElementById("tipFilters");
    const grid = document.getElementById("tipsGrid");
    if (!filterContainer || !grid) return;

    const buttons = filterContainer.querySelectorAll(".filter-pill");
    const cards = grid.querySelectorAll(".tip-card");

    buttons.forEach((btn) => {
        btn.addEventListener("click", () => {
            buttons.forEach((b) => b.classList.remove("active"));
            btn.classList.add("active");

            const filter = btn.dataset.filter || "all";
            cards.forEach((card) => {
                const cat = card.dataset.category || "";
                card.style.display = filter === "all" || cat === filter ? "flex" : "none";
            });
        });
    });
}

function initCharts() {
    if (typeof Chart === "undefined") {
        document.querySelectorAll(".chart-box canvas").forEach((canvas) => {
            const parent = canvas.parentElement;
            if (parent) {
                parent.innerHTML = '<div class="empty-state">Chart.js library could not be loaded (check internet connection for CDN).</div>';
            }
        });
        return;
    }

    Chart.defaults.font.family = '"Inter", "Segoe UI", system-ui, sans-serif';
    Chart.defaults.color = "#475569";

    const palette = [
        "#0ea5e9",
        "#10b981",
        "#6366f1",
        "#f59e0b",
        "#ec4899",
        "#14b8a6",
        "#8b5cf6",
        "#ef4444",
    ];

    // Dashboard charts
    const dashDataEl = document.getElementById("dashboardChartData");
    if (dashDataEl) {
        const data = JSON.parse(dashDataEl.textContent || "{}");
        renderDailyLineChart("dashboardDailyChart", data.daily?.labels || [], data.daily?.rates || []);
        renderApplianceDoughnut("dashboardApplianceChart", data.appliances?.labels || [], data.appliances?.values || [], palette);
    }

    // Appliance Tracker chart
    const appDataEl = document.getElementById("applianceChartData");
    if (appDataEl) {
        const data = JSON.parse(appDataEl.textContent || "{}");
        renderApplianceDoughnut("applianceDoughnutChart", data.labels || [], data.values || [], palette);
    }

    // Bill Calculator chart
    const calcDataEl = document.getElementById("calculatorChartData");
    if (calcDataEl) {
        const data = JSON.parse(calcDataEl.textContent || "{}");
        calculatorChartInstance = renderBillBreakdownChart(
            "calculatorBreakdownChart",
            data.labels || [],
            data.costs || []
        );
    }

    // Reports page (all 4 charts)
    const repDataEl = document.getElementById("reportsChartData");
    if (repDataEl) {
        const data = JSON.parse(repDataEl.textContent || "{}");
        renderDailyLineChart("reportDailyChart", data.daily?.labels || [], data.daily?.rates || []);
        renderMonthlyBarChart(
            "reportMonthlyChart",
            data.monthly?.labels || [],
            data.monthly?.units || [],
            data.monthly?.bills || []
        );
        renderApplianceDoughnut("reportApplianceChart", data.appliances?.labels || [], data.appliances?.values || [], palette);
        renderBillBreakdownChart(
            "reportBillChart",
            data.billBreakdown?.labels || [],
            data.billBreakdown?.costs || []
        );
    }
}

function renderDailyLineChart(canvasId, labels, values) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || labels.length === 0) return null;

    return new Chart(canvas, {
        type: "line",
        data: {
            labels,
            datasets: [
                {
                    label: "Daily Avg (kWh/day)",
                    data: values,
                    borderColor: "#0ea5e9",
                    backgroundColor: "rgba(14, 165, 233, 0.14)",
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: "#0284c7",
                    fill: true,
                    tension: 0.3,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, position: "top" },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: { display: true, text: "kWh / day" },
                    grid: { color: "#e2e8f0" },
                },
                x: {
                    grid: { display: false },
                },
            },
        },
    });
}

function renderMonthlyBarChart(canvasId, labels, units, bills) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || labels.length === 0) return null;

    return new Chart(canvas, {
        type: "bar",
        data: {
            labels,
            datasets: [
                {
                    label: "Units Consumed (kWh)",
                    data: units,
                    backgroundColor: "#10b981",
                    borderRadius: 6,
                    yAxisID: "y",
                },
                {
                    label: "Estimated Bill (₹)",
                    data: bills,
                    backgroundColor: "#0ea5e9",
                    borderRadius: 6,
                    yAxisID: "y1",
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    position: "left",
                    title: { display: true, text: "Units (kWh)" },
                    grid: { color: "#e2e8f0" },
                },
                y1: {
                    beginAtZero: true,
                    position: "right",
                    title: { display: true, text: "Bill (₹)" },
                    grid: { drawOnChartArea: false },
                },
                x: {
                    grid: { display: false },
                },
            },
        },
    });
}

function renderApplianceDoughnut(canvasId, labels, values, palette) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || labels.length === 0) return null;

    return new Chart(canvas, {
        type: "doughnut",
        data: {
            labels,
            datasets: [
                {
                    label: "Estimated kWh",
                    data: values,
                    backgroundColor: labels.map((_, idx) => palette[idx % palette.length]),
                    borderWidth: 2,
                    borderColor: "#ffffff",
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "60%",
            plugins: {
                legend: { position: "right" },
                tooltip: {
                    callbacks: {
                        label: (ctx) => `${ctx.label}: ${Number(ctx.parsed).toFixed(2)} kWh`,
                    },
                },
            },
        },
    });
}

function renderBillBreakdownChart(canvasId, labels, costs) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || labels.length === 0) return null;

    return new Chart(canvas, {
        type: "bar",
        data: {
            labels,
            datasets: [
                {
                    label: "Slab Cost (₹)",
                    data: costs,
                    backgroundColor: ["#10b981", "#0ea5e9", "#f59e0b", "#ef4444"],
                    borderRadius: 8,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => `Slab Cost: ₹${Number(ctx.parsed.y).toFixed(2)}`,
                    },
                },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: { display: true, text: "Cost (₹)" },
                    grid: { color: "#e2e8f0" },
                },
                x: {
                    grid: { display: false },
                },
            },
        },
    });
}

function escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = String(text ?? "");
    return div.innerHTML;
}
