const api = window.spendWiseApi;
let currentUser = null;
let currentPage = "login";
let noticeDismissTimer = null;
let dashboardLoadVersion = 0;

const pageTitles = {
    dashboard: "Dashboard", transactions: "Transactions", categories: "Categories",
    budgets: "Budgets", reports: "Reports", profile: "Profile & Settings",
    users: "User Management", login: "Login", register: "Register"
};
const guestPages = new Set(["login", "register"]);
const money = value => `${Number(value || 0).toLocaleString("en-GB", { minimumFractionDigits: 2, maximumFractionDigits: 2 })} KM`;
const currentMonth = () => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}`;
};
const dateToday = () => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
};

function showNotice(message, kind = "info") {
    const notice = document.getElementById("global-notice");
    if (!notice) return;
    clearTimeout(noticeDismissTimer);
    notice.textContent = message || "";
    notice.dataset.kind = kind;
    notice.hidden = !message;
    notice.setAttribute("role", kind === "error" ? "alert" : "status");
    if (message) {
        noticeDismissTimer = setTimeout(() => {
            notice.hidden = true;
            notice.textContent = "";
        }, 4500);
    }
}

function updateShell() {
    const name = currentUser?.full_name || "Not signed in";
    const initials = currentUser?.full_name?.trim().split(/\s+/).slice(0, 2).map(part => part[0]).join("").toUpperCase() || "?";
    document.getElementById("sidebar-user-name").textContent = name;
    document.getElementById("sidebar-user-role").textContent = currentUser?.role || "Guest";
    document.getElementById("sidebar-avatar").textContent = initials;
    document.getElementById("topbar-avatar").textContent = initials;
    document.querySelectorAll("[data-auth-only]").forEach(element => { element.hidden = !currentUser; });
    document.querySelectorAll("[data-guest-only]").forEach(element => { element.hidden = Boolean(currentUser); });
    document.querySelectorAll("[data-admin-only]").forEach(element => { element.hidden = currentUser?.role !== "admin"; });
}

async function showPage(pageId) {
    if (!Object.hasOwn(pageTitles, pageId)) pageId = currentUser ? "dashboard" : "login";
    if (!guestPages.has(pageId) && !currentUser) {
        showNotice("Please log in to view your account.", "warning");
        pageId = "login";
    }
    if (pageId === "users" && currentUser?.role !== "admin") {
        showNotice("User management is available to administrators only.", "error");
        pageId = "dashboard";
    }
    if (pageId !== "dashboard") dashboardLoadVersion += 1;

    const container = document.getElementById("view-container");
    try {
        const response = await fetch(`views/${pageId}.html`, { cache: "no-store" });
        if (!response.ok) throw new Error(`Unable to load the ${pageId} page.`);
        container.innerHTML = await response.text();
        updateShell();
        container.querySelectorAll(".page-section").forEach(section => section.classList.remove("hidden"));
        document.getElementById("page-title").textContent = pageTitles[pageId];
        document.querySelectorAll(".nav-link[data-page]").forEach(link => link.classList.toggle("active", link.dataset.page === pageId));
        currentPage = pageId;
        history.replaceState(null, "", `#${pageId}`);
        await initializePage(pageId);
        window.scrollTo({ top: 0, behavior: "smooth" });
    } catch (error) {
        showNotice(error.message || "Unable to load this page.", "error");
        container.innerHTML = "<p class='muted-text'>The page could not be loaded.</p>";
    }
}

function escapeHtml(value) {
    return String(value ?? "").replace(/[&<>"']/g, char => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[char]);
}

function makeAction(label, action, id, className = "secondary-button") {
    const button = document.createElement("button");
    button.type = "button";
    button.className = className;
    button.textContent = label;
    button.dataset.action = action;
    button.dataset.id = String(id);
    return button;
}

function fillSelect(select, records, selectedId, emptyText, filter = () => true) {
    select.replaceChildren();
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = emptyText;
    select.append(placeholder);
    records.filter(filter).forEach(record => {
        const option = document.createElement("option");
        option.value = String(record.id);
        option.textContent = record.name;
        option.selected = Number(selectedId) === Number(record.id);
        select.append(option);
    });
}

async function setupOwnerSelect(id) {
    if (currentUser?.role !== "admin") return null;
    const users = await api.get("/users");
    const select = document.getElementById(id);
    select.required = true;
    fillSelect(select, users.map(user => ({ id: user.id, name: `${user.full_name} (${user.email})` })), currentUser.id, "Choose an owner");
    return users;
}

function currentActorId() { return Number(currentUser?.id); }

function renderDashboard({ user, transactions, budgets, categories }) {
    const categoryById = new Map(categories.map(category => [Number(category.id), category.name]));
    const month = currentMonth();
    const monthTransactions = transactions.filter(item => item.transaction_date.startsWith(month));
    const income = monthTransactions.filter(item => item.type === "income").reduce((sum, item) => sum + Number(item.amount), 0);
    const expenses = monthTransactions.filter(item => item.type === "expense").reduce((sum, item) => sum + Number(item.amount), 0);
    document.getElementById("dashboard-welcome").textContent = `Welcome, ${user.full_name}`;
    document.getElementById("balance").textContent = money(income - expenses);
    document.getElementById("income").textContent = money(income);
    document.getElementById("expenses").textContent = money(expenses);

    const categoryTotals = new Map();
    monthTransactions.filter(item => item.type === "expense").forEach(item => {
        const key = Number(item.category_id);
        categoryTotals.set(key, (categoryTotals.get(key) || 0) + Number(item.amount));
    });
    const spendingHost = document.getElementById("dashboard-spending");
    spendingHost.replaceChildren();
    const maxSpend = Math.max(...categoryTotals.values(), 0);
    categoryTotals.forEach((amount, categoryId) => {
        const expenseLevel = amount <= maxSpend / 3 ? "expense-low" : amount <= maxSpend * 2 / 3 ? "expense-medium" : "expense-high";
        const row = document.createElement("div");
        row.className = "chart-row";
        const name = document.createElement("span");
        name.textContent = categoryById.get(categoryId) || "Category";
        const track = document.createElement("div");
        track.className = "bar-track";
        const bar = document.createElement("div");
        bar.className = `bar ${expenseLevel}`;
        bar.style.width = `${Math.max(4, amount / maxSpend * 100)}%`;
        track.append(bar);
        const total = document.createElement("strong");
        total.className = expenseLevel;
        total.textContent = money(amount);
        row.append(name, track, total);
        spendingHost.append(row);
    });
    document.getElementById("dashboard-spending-empty").hidden = categoryTotals.size > 0;

    const monthBudgets = budgets.filter(item => item.month.startsWith(month));
    const budgetTotal = monthBudgets.reduce((sum, item) => sum + Number(item.amount_limit), 0);
    document.getElementById("dashboard-budget-spent").textContent = money(expenses);
    document.getElementById("dashboard-budget-limit").textContent = `of ${money(budgetTotal)}`;
    document.getElementById("dashboard-budget-progress").style.width = `${budgetTotal ? Math.min(100, expenses / budgetTotal * 100) : 0}%`;
    document.getElementById("dashboard-budget-message").textContent = budgetTotal ? `${money(budgetTotal - expenses)} remaining this month` : "No budgets set for this month.";

    const recentBody = document.getElementById("recent-transactions");
    recentBody.replaceChildren();
    transactions.slice().sort((a, b) => b.transaction_date.localeCompare(a.transaction_date)).slice(0, 5).forEach(item => {
        const row = document.createElement("tr");
        [item.description, item.transaction_date, categoryById.get(Number(item.category_id)) || "—", `${item.type === "income" ? "+" : "−"}${money(item.amount)}`].forEach(value => {
            const cell = document.createElement("td"); cell.textContent = value; row.append(cell);
        });
        recentBody.append(row);
    });
    document.getElementById("dashboard-transactions-empty").hidden = transactions.length > 0;
}

async function refreshDashboard(userId) {
    const version = ++dashboardLoadVersion;
    const selector = document.getElementById("dashboard-user-select");
    const loading = document.getElementById("dashboard-loading");
    const content = document.getElementById("dashboard-content");
    const viewingUser = document.getElementById("dashboard-viewing-user");
    const selectedOption = selector?.selectedOptions[0];
    const selectedName = selectedOption?.dataset.fullName || selectedOption?.textContent || currentUser.full_name;

    content.hidden = true;
    loading.textContent = `Loading ${selectedName}'s spending overview…`;
    loading.hidden = false;
    if (selector) selector.disabled = true;

    try {
        const path = currentUser.role === "admin"
            ? `/dashboard/overview?user_id=${encodeURIComponent(userId)}`
            : "/dashboard/overview";
        const data = await api.get(path);
        if (version !== dashboardLoadVersion || currentPage !== "dashboard" || !currentUser) return;

        renderDashboard(data);
        viewingUser.textContent = currentUser.role === "admin" && Number(data.user.id) === Number(currentUser.id)
            ? `My spending · ${data.user.full_name}`
            : `Viewing ${data.user.full_name}'s spending`;
        content.hidden = false;
    } catch (error) {
        if (version !== dashboardLoadVersion || currentPage !== "dashboard" || !currentUser) return;
        viewingUser.textContent = "The selected overview could not be loaded.";
        showNotice(error.message || "Unable to load this spending overview.", "error");
    } finally {
        if (version === dashboardLoadVersion) {
            loading.hidden = true;
            if (selector) selector.disabled = false;
        }
    }
}

async function loadDashboard() {
    const actorId = currentActorId();
    const loadVersion = ++dashboardLoadVersion;
    if (currentUser.role === "admin") {
        const users = await api.get("/users");
        if (loadVersion !== dashboardLoadVersion || currentPage !== "dashboard" || !currentUser || currentActorId() !== actorId) return;
        const selector = document.getElementById("dashboard-user-select");
        selector.replaceChildren();

        const ownOption = document.createElement("option");
        ownOption.value = String(currentUser.id);
        ownOption.textContent = "My spending";
        ownOption.dataset.fullName = currentUser.full_name;
        selector.append(ownOption);

        users.filter(user => Number(user.id) !== Number(currentUser.id)).forEach(user => {
            const option = document.createElement("option");
            option.value = String(user.id);
            option.textContent = `${user.full_name} (${user.email})`;
            option.dataset.fullName = user.full_name;
            selector.append(option);
        });

        selector.value = String(currentUser.id);
        selector.addEventListener("change", () => refreshDashboard(Number(selector.value)));
    }

    await refreshDashboard(Number(currentUser.id));
}

async function loadTransactions() {
    const [transactions, categories] = await Promise.all([api.get("/transactions"), api.get("/categories")]);
    await setupOwnerSelect("transaction-owner");
    const categoryById = new Map(categories.map(item => [Number(item.id), item.name]));
    const categorySelect = document.getElementById("transaction-category");
    const ownerSelect = document.getElementById("transaction-owner");
    const activeOwner = () => currentUser.role === "admin" ? Number(ownerSelect.value) : currentActorId();
    const refreshOptions = () => fillSelect(categorySelect, categories, categorySelect.value, "Choose a category", item => item.type === document.getElementById("transaction-type").value && Number(item.user_id) === activeOwner());
    refreshOptions();
    document.getElementById("transaction-type").addEventListener("change", refreshOptions);
    if (currentUser.role === "admin") ownerSelect.addEventListener("change", refreshOptions);
    const body = document.getElementById("transaction-list");
    body.replaceChildren();
    transactions.slice().sort((a, b) => b.transaction_date.localeCompare(a.transaction_date)).forEach(item => {
        const row = document.createElement("tr");
        [item.description, item.transaction_date, categoryById.get(Number(item.category_id)) || "—", item.type, money(item.amount)].forEach(value => { const cell = document.createElement("td"); cell.textContent = value; row.append(cell); });
        const actions = document.createElement("td");
        actions.className = "table-actions";
        actions.append(makeAction("Edit", "edit-transaction", item.id), makeAction("Delete", "delete-transaction", item.id, "danger-button"));
        row.append(actions); body.append(row);
    });
    document.getElementById("transaction-count").textContent = `${transactions.length} records`;
    document.getElementById("transaction-empty").hidden = transactions.length > 0;
    document.getElementById("transaction-date").value = dateToday();

    document.getElementById("transaction-form").addEventListener("submit", async event => {
        event.preventDefault();
        const id = document.getElementById("transaction-id").value;
        const data = {
            description: document.getElementById("transaction-name").value.trim(),
            amount: Number(document.getElementById("transaction-amount").value),
            type: document.getElementById("transaction-type").value,
            category_id: Number(categorySelect.value),
            transaction_date: document.getElementById("transaction-date").value
        };
        if (currentUser.role === "admin") data.user_id = activeOwner();
        try {
            if (id) await api.put(`/transactions/${id}`, data); else await api.post("/transactions", data);
            await showPage("transactions"); showNotice("Transaction saved.", "success");
        } catch (error) { showNotice(error.message, "error"); }
    });
    document.getElementById("transaction-cancel-edit").addEventListener("click", () => showPage("transactions"));
    body.addEventListener("click", async event => {
        const button = event.target.closest("button[data-action]"); if (!button) return;
        const item = transactions.find(record => Number(record.id) === Number(button.dataset.id));
        if (button.dataset.action === "edit-transaction" && item) {
            document.getElementById("transaction-id").value = item.id;
            if (currentUser.role === "admin") { ownerSelect.value = String(item.user_id); refreshOptions(); }
            document.getElementById("transaction-name").value = item.description;
            document.getElementById("transaction-amount").value = item.amount;
            document.getElementById("transaction-type").value = item.type;
            refreshOptions(); categorySelect.value = String(item.category_id);
            document.getElementById("transaction-date").value = item.transaction_date;
            document.getElementById("transaction-form-heading").textContent = "Edit transaction";
            document.getElementById("transaction-submit").textContent = "Save changes";
            document.getElementById("transaction-cancel-edit").hidden = false;
        } else if (button.dataset.action === "delete-transaction" && confirm("Delete this transaction?")) {
            try { await api.delete(`/transactions/${button.dataset.id}`); await showPage("transactions"); showNotice("Transaction deleted.", "success"); }
            catch (error) { showNotice(error.message, "error"); }
        }
    });
}

async function loadCategories() {
    const categories = await api.get("/categories");
    await setupOwnerSelect("category-owner");
    const body = document.getElementById("category-list"); body.replaceChildren();
    categories.forEach(item => {
        const row = document.createElement("tr");
        [item.name, item.type].forEach(value => { const cell = document.createElement("td"); cell.textContent = value; row.append(cell); });
        if (currentUser.role === "admin") { const ownerCell = document.createElement("td"); ownerCell.textContent = String(item.user_id); row.append(ownerCell); }
        const actions = document.createElement("td");
        actions.className = "table-actions";
        actions.append(makeAction("Edit", "edit-category", item.id), makeAction("Delete", "delete-category", item.id, "danger-button"));
        row.append(actions); body.append(row);
    });
    document.getElementById("category-empty").hidden = categories.length > 0;
    document.getElementById("category-form").addEventListener("submit", async event => {
        event.preventDefault();
        const id = document.getElementById("category-id").value;
        const data = { name: document.getElementById("category-name").value.trim(), type: document.getElementById("category-type").value };
        if (!id && currentUser.role === "admin") data.user_id = Number(document.getElementById("category-owner").value);
        try { if (id) await api.put(`/categories/${id}`, data); else await api.post("/categories", data); await showPage("categories"); showNotice("Category saved.", "success"); }
        catch (error) { showNotice(error.message, "error"); }
    });
    document.getElementById("category-cancel-edit").addEventListener("click", () => showPage("categories"));
    body.addEventListener("click", async event => {
        const button = event.target.closest("button[data-action]"); if (!button) return;
        const item = categories.find(record => Number(record.id) === Number(button.dataset.id));
        if (button.dataset.action === "edit-category" && item) {
            document.getElementById("category-id").value = item.id;
            if (currentUser.role === "admin") { const owner = document.getElementById("category-owner"); owner.value = String(item.user_id); owner.disabled = true; }
            document.getElementById("category-name").value = item.name;
            document.getElementById("category-type").value = item.type;
            document.getElementById("category-form-heading").textContent = "Edit category";
            document.getElementById("category-cancel-edit").hidden = false;
        } else if (button.dataset.action === "delete-category" && confirm("Deleting this category also removes its related transactions and budgets. Continue?")) {
            try { await api.delete(`/categories/${button.dataset.id}`); await showPage("categories"); showNotice("Category and related records deleted.", "success"); }
            catch (error) { showNotice(error.message, "error"); }
        }
    });
}

async function loadBudgets() {
    const [budgets, categories, transactions] = await Promise.all([api.get("/budgets"), api.get("/categories"), api.get("/transactions")]);
    await setupOwnerSelect("budget-owner");
    const expenses = transactions.filter(item => item.type === "expense");
    const categoryById = new Map(categories.map(item => [Number(item.id), item.name]));
    const categorySelect = document.getElementById("budget-category");
    const ownerSelect = document.getElementById("budget-owner");
    const activeOwner = () => currentUser.role === "admin" ? Number(ownerSelect.value) : currentActorId();
    const refreshCategories = selected => fillSelect(categorySelect, categories, selected ?? categorySelect.value, "Choose a category", item => item.type === "expense" && Number(item.user_id) === activeOwner());
    refreshCategories();
    if (currentUser.role === "admin") ownerSelect.addEventListener("change", () => refreshCategories());
    const monthInput = document.getElementById("budget-month"); monthInput.value = currentMonth();
    const monthBudgets = budgets.filter(item => item.month.startsWith(monthInput.value));
    const spentTotal = expenses.filter(item => item.transaction_date.startsWith(monthInput.value)).reduce((sum, item) => sum + Number(item.amount), 0);
    const limitTotal = monthBudgets.reduce((sum, item) => sum + Number(item.amount_limit), 0);
    document.getElementById("budget-total").textContent = money(limitTotal);
    document.getElementById("budget-spent").textContent = money(spentTotal);
    document.getElementById("budget-remaining").textContent = money(limitTotal - spentTotal);

    const body = document.getElementById("budget-list"); body.replaceChildren();
    budgets.slice().sort((a, b) => b.month.localeCompare(a.month)).forEach(item => {
        const spent = expenses.filter(transaction => Number(transaction.category_id) === Number(item.category_id) && transaction.transaction_date.startsWith(item.month.slice(0, 7))).reduce((sum, transaction) => sum + Number(transaction.amount), 0);
        const row = document.createElement("tr");
        [categoryById.get(Number(item.category_id)) || "—", item.month.slice(0, 7), money(spent), money(item.amount_limit)].forEach(value => { const cell = document.createElement("td"); cell.textContent = value; row.append(cell); });
        const actions = document.createElement("td"); actions.className = "table-actions"; actions.append(makeAction("Edit", "edit-budget", item.id), makeAction("Delete", "delete-budget", item.id, "danger-button")); row.append(actions); body.append(row);
    });
    document.getElementById("budget-empty").hidden = budgets.length > 0;
    document.getElementById("budget-form").addEventListener("submit", async event => {
        event.preventDefault();
        const id = document.getElementById("budget-id").value;
        const data = { category_id: Number(categorySelect.value), amount_limit: Number(document.getElementById("budget-amount").value), month: `${monthInput.value}-01` };
        if (currentUser.role === "admin") data.user_id = activeOwner();
        try { if (id) await api.put(`/budgets/${id}`, data); else await api.post("/budgets", data); await showPage("budgets"); showNotice("Budget saved.", "success"); }
        catch (error) { showNotice(error.message, "error"); }
    });
    document.getElementById("budget-cancel-edit").addEventListener("click", () => showPage("budgets"));
    body.addEventListener("click", async event => {
        const button = event.target.closest("button[data-action]"); if (!button) return;
        const item = budgets.find(record => Number(record.id) === Number(button.dataset.id));
        if (button.dataset.action === "edit-budget" && item) {
            document.getElementById("budget-id").value = item.id;
            if (currentUser.role === "admin") ownerSelect.value = String(item.user_id);
            refreshCategories(item.category_id);
            document.getElementById("budget-amount").value = item.amount_limit;
            monthInput.value = item.month.slice(0, 7);
            document.getElementById("budget-form-heading").textContent = "Edit budget";
            document.getElementById("budget-cancel-edit").hidden = false;
        } else if (button.dataset.action === "delete-budget" && confirm("Delete this budget?")) {
            try { await api.delete(`/budgets/${button.dataset.id}`); await showPage("budgets"); showNotice("Budget deleted.", "success"); }
            catch (error) { showNotice(error.message, "error"); }
        }
    });
}

async function loadReports() {
    const [transactions, categories] = await Promise.all([api.get("/transactions"), api.get("/categories")]);
    const month = currentMonth();
    const records = transactions.filter(item => item.transaction_date.startsWith(month));
    const income = records.filter(item => item.type === "income").reduce((sum, item) => sum + Number(item.amount), 0);
    const expenseRecords = records.filter(item => item.type === "expense");
    const expenses = expenseRecords.reduce((sum, item) => sum + Number(item.amount), 0);
    document.getElementById("report-income").textContent = money(income);
    document.getElementById("report-expenses").textContent = money(expenses);
    document.getElementById("report-savings").textContent = money(income - expenses);
    const categoryById = new Map(categories.map(item => [Number(item.id), item.name]));
    const totals = new Map();
    expenseRecords.forEach(item => totals.set(Number(item.category_id), (totals.get(Number(item.category_id)) || 0) + Number(item.amount)));
    const host = document.getElementById("report-breakdown"); host.replaceChildren();
    totals.forEach((amount, id) => {
        const row = document.createElement("div"); row.className = "report-row";
        const name = document.createElement("span"); name.textContent = categoryById.get(id) || "Category";
        const value = document.createElement("strong"); value.textContent = money(amount);
        row.append(name, value); host.append(row);
    });
    document.getElementById("report-empty").hidden = totals.size > 0;
    document.getElementById("currency-convert-form").addEventListener("submit", async event => {
        event.preventDefault();
        const output = document.getElementById("currency-convert-message"); output.textContent = "Getting the latest reference rate…";
        const query = new URLSearchParams({ amount: document.getElementById("convert-amount").value, from: document.getElementById("convert-from").value, to: document.getElementById("convert-to").value });
        try {
            const conversion = await api.get(`/exchange/convert?${query}`);
            output.textContent = `${Number(conversion.amount).toLocaleString()} ${conversion.from} = ${Number(conversion.converted_amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${conversion.to} (rate date ${conversion.date}).`;
        } catch (error) { output.textContent = error.message; showNotice(error.message, "error"); }
    });
}

async function loadProfile() {
    const [profile, settings] = await Promise.all([api.get("/auth/me"), api.get(`/user-settings/${currentActorId()}`)]);
    document.getElementById("profile-name").value = profile.full_name;
    document.getElementById("profile-email").value = profile.email;
    document.getElementById("preferred-currency").value = settings.preferred_currency;
    document.getElementById("profile-form").addEventListener("submit", async event => {
        event.preventDefault();
        const data = { full_name: document.getElementById("profile-name").value.trim(), email: document.getElementById("profile-email").value.trim() };
        const password = document.getElementById("profile-password").value;
        if (password) data.password = password;
        try {
            currentUser = await api.patch("/auth/me", data);
            await api.put(`/user-settings/${currentActorId()}`, { preferred_currency: document.getElementById("preferred-currency").value });
            document.getElementById("profile-password").value = "";
            updateShell(); showNotice("Profile and settings saved.", "success");
        } catch (error) { showNotice(error.message, "error"); }
    });
}

async function loadUsers() {
    const [users, settings] = await Promise.all([api.get("/users"), api.get("/user-settings")]);
    const body = document.getElementById("user-list"); body.replaceChildren();
    users.forEach(user => {
        const row = document.createElement("tr");
        const nameCell = document.createElement("td");
        const nameInput = document.createElement("input"); nameInput.className = "form-control"; nameInput.maxLength = 100; nameInput.value = user.full_name; nameInput.dataset.nameId = user.id;
        nameCell.append(nameInput); row.append(nameCell);
        const emailCell = document.createElement("td");
        const emailInput = document.createElement("input"); emailInput.className = "form-control"; emailInput.type = "email"; emailInput.maxLength = 254; emailInput.value = user.email; emailInput.dataset.emailId = user.id;
        emailCell.append(emailInput); row.append(emailCell);
        const roleCell = document.createElement("td");
        const role = document.createElement("select"); role.className = "form-select role-select"; role.dataset.roleId = user.id;
        ["user", "admin"].forEach(value => { const option = document.createElement("option"); option.value = value; option.textContent = value; option.selected = user.role === value; role.append(option); });
        roleCell.append(role); row.append(roleCell);
        const actions = document.createElement("td");
        actions.className = "table-actions";
        actions.append(makeAction("Save details", "save-user", user.id), makeAction("Save role", "save-role", user.id), makeAction("Delete", "delete-user", user.id, "danger-button"));
        row.append(actions); body.append(row);
    });
    document.getElementById("user-empty").hidden = users.length > 0;
    const settingsOwner = document.getElementById("settings-owner");
    fillSelect(settingsOwner, users.map(user => ({ id: user.id, name: `${user.full_name} (${user.email})` })), null, "Choose an account");
    const settingsBody = document.getElementById("settings-list"); settingsBody.replaceChildren();
    settings.forEach(item => {
        const row = document.createElement("tr");
        const owner = document.createElement("td"); owner.textContent = String(item.user_id); row.append(owner);
        const currencyCell = document.createElement("td");
        const currency = document.createElement("select"); currency.className = "form-select"; currency.dataset.settingsId = item.user_id;
        ["BAM", "EUR", "USD"].forEach(value => { const option = document.createElement("option"); option.value = value; option.textContent = value; option.selected = value === item.preferred_currency; currency.append(option); });
        currencyCell.append(currency); row.append(currencyCell);
        const actions = document.createElement("td"); actions.className = "table-actions"; actions.append(makeAction("Save", "save-settings", item.user_id), makeAction("Delete", "delete-settings", item.user_id, "danger-button")); row.append(actions); settingsBody.append(row);
    });
    document.getElementById("settings-empty").hidden = settings.length > 0;
    document.getElementById("admin-settings-form").addEventListener("submit", async event => {
        event.preventDefault();
        try { await api.post("/user-settings", { user_id: Number(settingsOwner.value), preferred_currency: document.getElementById("settings-currency").value }); await showPage("users"); showNotice("Settings created.", "success"); }
        catch (error) { showNotice(error.message, "error"); }
    });
    settingsBody.addEventListener("click", async event => {
        const button = event.target.closest("button[data-action]"); if (!button) return;
        const id = Number(button.dataset.id);
        if (button.dataset.action === "save-settings") {
            try { await api.put(`/user-settings/${id}`, { preferred_currency: settingsBody.querySelector(`[data-settings-id="${id}"]`).value }); await showPage("users"); showNotice("Settings saved.", "success"); }
            catch (error) { showNotice(error.message, "error"); }
        } else if (button.dataset.action === "delete-settings" && confirm("Delete these settings? The user can no longer open their profile until settings are recreated.")) {
            try { await api.delete(`/user-settings/${id}`); await showPage("users"); showNotice("Settings deleted.", "success"); }
            catch (error) { showNotice(error.message, "error"); }
        }
    });
    document.getElementById("admin-user-form").addEventListener("submit", async event => {
        event.preventDefault();
        const data = { full_name: document.getElementById("admin-user-name").value.trim(), email: document.getElementById("admin-user-email").value.trim(), password: document.getElementById("admin-user-password").value };
        try { await api.post("/users", data); await showPage("users"); showNotice("Regular user created.", "success"); }
        catch (error) { showNotice(error.message, "error"); }
    });
    body.addEventListener("click", async event => {
        const button = event.target.closest("button[data-action]"); if (!button) return;
        const id = Number(button.dataset.id);
        if (button.dataset.action === "save-user") {
            const full_name = body.querySelector(`[data-name-id="${id}"]`).value.trim();
            const email = body.querySelector(`[data-email-id="${id}"]`).value.trim();
            try { await api.patch(`/users/${id}`, { full_name, email }); await showPage("users"); showNotice("User details saved.", "success"); }
            catch (error) { showNotice(error.message, "error"); }
        } else if (button.dataset.action === "save-role") {
            const role = body.querySelector(`[data-role-id="${id}"]`).value;
            try { await api.patch(`/users/${id}/role`, { role }); await showPage("users"); showNotice("User role updated.", "success"); }
            catch (error) { showNotice(error.message, "error"); }
        } else if (button.dataset.action === "delete-user") {
            if (id === currentActorId()) { showNotice("You cannot delete the account you are using.", "warning"); return; }
            if (confirm("Delete this user and their settings, categories, transactions, and budgets?")) {
                try { await api.delete(`/users/${id}`); await showPage("users"); showNotice("User and related records deleted.", "success"); }
                catch (error) { showNotice(error.message, "error"); }
            }
        }
    });
}

async function initializePage(pageId) {
    if (pageId === "dashboard") await loadDashboard();
    if (pageId === "transactions") await loadTransactions();
    if (pageId === "categories") await loadCategories();
    if (pageId === "budgets") await loadBudgets();
    if (pageId === "reports") await loadReports();
    if (pageId === "profile") await loadProfile();
    if (pageId === "users") await loadUsers();
    if (pageId === "login") {
        document.getElementById("login-form").addEventListener("submit", async event => {
            event.preventDefault();
            try {
                const result = await api.post("/auth/login", { email: document.getElementById("login-email").value.trim(), password: document.getElementById("login-password").value }, { publicRequest: true });
                localStorage.setItem(api.tokenKey, result.token);
                currentUser = result.user; updateShell(); showNotice("Signed in successfully.", "success"); await showPage("dashboard");
            } catch (error) { showNotice(error.message, "error"); }
        });
    }
    if (pageId === "register") {
        document.getElementById("register-form").addEventListener("submit", async event => {
            event.preventDefault();
            const password = document.getElementById("register-password").value;
            const confirmation = document.getElementById("confirm-password").value;
            if (password !== confirmation) { showNotice("Password confirmation does not match.", "error"); return; }
            try {
                await api.post("/auth/register", { full_name: document.getElementById("full-name").value.trim(), email: document.getElementById("register-email").value.trim(), password, password_confirmation: confirmation }, { publicRequest: true });
                showNotice("Account created. Please log in.", "success");
                document.getElementById("register-form").reset();
            } catch (error) { showNotice(error.message, "error"); }
        });
    }
}

document.addEventListener("click", event => {
    const link = event.target.closest("[data-page]");
    if (link) { event.preventDefault(); showPage(link.dataset.page); }
});
document.getElementById("logout-button").addEventListener("click", async () => {
    try { await api.post("/auth/logout", {}); } catch { /* The local session is cleared even if the server is offline. */ }
    localStorage.removeItem(api.tokenKey); currentUser = null; updateShell(); showNotice("You have logged out.", "success"); showPage("login");
});
window.addEventListener("spendwise:unauthorized", () => {
    currentUser = null; updateShell(); showNotice("Your session expired. Please log in again.", "warning");
    if (!guestPages.has(currentPage)) showPage("login");
});
window.addEventListener("spendwise:forbidden", event => showNotice(event.detail, "error"));
window.addEventListener("spendwise:loading", event => { document.getElementById("api-loading").hidden = !event.detail; });
window.addEventListener("hashchange", () => showPage(location.hash.slice(1) || (currentUser ? "dashboard" : "login")));

async function startApp() {
    const token = localStorage.getItem(api.tokenKey);
    if (token) {
        try { currentUser = await api.get("/auth/me"); }
        catch { localStorage.removeItem(api.tokenKey); currentUser = null; }
    }
    updateShell();
    const requestedPage = location.hash.slice(1);
    const initialPage = requestedPage || (currentUser ? "dashboard" : "login");
    await showPage(initialPage);
}

startApp();
