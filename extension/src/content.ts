import {
  apiRequest,
  openExtensionOptions,
  type Concessionaire,
  type Directorate,
  type Meeting,
  type PriorityProcess,
  type PriorityStatus,
  type ProcessSearchResult,
} from "./api.ts";

const hostId = "prioridades-sei-extension-root";
const existing = document.getElementById(hostId);
if (existing) {
  existing.remove();
} else {
  mountPanel();
}

function mountPanel(): void {
  const host = document.createElement("div");
  host.id = hostId;
  const shadow = host.attachShadow({ mode: "open" });
  shadow.innerHTML = `
    <style>
      :host { all: initial; }
      * { box-sizing: border-box; }
      button, input, select, textarea { font: inherit; }
      .launcher { position: fixed; right: 18px; bottom: 18px; z-index: 2147483647;
        border: 0; border-radius: 999px; padding: 12px 18px; color: #fff;
        background: #145da0; box-shadow: 0 4px 18px #0004; font: 600 14px system-ui; cursor: pointer; }
      .panel { position: fixed; right: 18px; bottom: 72px; z-index: 2147483647;
        display: flex; flex-direction: column; width: min(460px, calc(100vw - 32px));
        max-height: min(82vh, 780px); overflow: hidden; border: 1px solid #c8d1da;
        border-radius: 12px; background: #fff; color: #17212b; box-shadow: 0 10px 38px #0004;
        font: 14px/1.45 system-ui, sans-serif; }
      .panel[hidden] { display: none; }
      header { display: flex; align-items: center; justify-content: space-between;
        padding: 13px 16px; background: #145da0; color: white; }
      header strong { font-size: 16px; }
      header button { border: 0; background: transparent; color: white; cursor: pointer; font-size: 20px; }
      main { overflow: auto; padding: 14px; }
      h2 { margin: 16px 0 8px; font-size: 15px; }
      label { display: block; margin: 9px 0 3px; font-weight: 600; }
      input, select, textarea { width: 100%; padding: 7px 9px; border: 1px solid #aeb8c2;
        border-radius: 5px; background: white; color: #17212b; }
      textarea { min-height: 58px; resize: vertical; }
      select[multiple] { min-height: 72px; }
      .row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
      .actions { display: flex; gap: 7px; margin-top: 9px; }
      .actions button, .result button { border: 0; border-radius: 5px; padding: 7px 10px;
        background: #145da0; color: white; cursor: pointer; }
      .actions .secondary, .result .secondary { background: #e8eef4; color: #17212b; }
      .result, .priority { padding: 9px 0; border-bottom: 1px solid #e1e6eb; }
      .result p, .priority p { margin: 3px 0 7px; }
      .muted { color: #526170; font-size: 12px; }
      .error { min-height: 1.25rem; color: #a02020; }
      .manage { margin: 4px 0 12px; border: 0; background: none; color: #145da0;
        text-decoration: underline; cursor: pointer; }
    </style>
    <button class="launcher" id="toggle" type="button">Prioridades</button>
    <section class="panel" id="panel" aria-label="Gestão de processos prioritários" hidden>
      <header><strong>Processos prioritários</strong><button id="close" type="button" aria-label="Fechar">×</button></header>
      <main>
        <button class="manage" id="manage" type="button">Abrir cadastros e reuniões</button>
        <p class="error" id="error" role="status" aria-live="polite"></p>
        <form id="search-form">
          <label for="query">Localizar processo no SEI</label>
          <input id="query" name="query" type="search" minlength="2" placeholder="Número ou palavras-chave" required />
          <div class="actions"><button type="submit">Pesquisar</button></div>
        </form>
        <div id="search-results"></div>
        <h2>Fila da equipe</h2>
        <div id="priority-list"></div>
        <form id="priority-form" hidden>
          <h2 id="form-title">Cadastrar processo prioritário</h2>
          <label for="process-number">Número do processo SEI</label>
          <input id="process-number" name="process_number" maxlength="80" required />
          <label for="subject">Assunto</label>
          <input id="subject" name="subject" maxlength="255" required />
          <label for="description">Descrição</label>
          <textarea id="description" name="description"></textarea>
          <div class="row">
            <div><label for="responsible">Responsável</label><input id="responsible" name="responsible" /></div>
            <div><label for="responsible-management">Gerência responsável</label><input id="responsible-management" name="responsible_management" /></div>
          </div>
          <label for="responsible-collaborator">Colaborador responsável</label>
          <input id="responsible-collaborator" name="responsible_collaborator" />
          <label for="impediments">Impedimentos</label>
          <textarea id="impediments" name="impediments"></textarea>
          <div class="row">
            <div><label for="status">Situação</label><select id="status" name="status_id" required></select></div>
            <div><label for="due-date">Prazo</label><input id="due-date" name="due_date" type="date" /></div>
          </div>
          <label for="justification">Justificativa</label>
          <textarea id="justification" name="justification"></textarea>
          <label for="directorate">Diretoria relatora</label>
          <select id="directorate" name="reporting_directorate_id"></select>
          <label for="concessionaires">Concessionárias vinculadas (Ctrl/Command para selecionar mais de uma)</label>
          <select id="concessionaires" name="concessionaire_ids" multiple></select>
          <label for="meetings">Reuniões vinculadas</label>
          <select id="meetings" name="meeting_ids" multiple></select>
          <label for="notes">Observações</label>
          <textarea id="notes" name="notes"></textarea>
          <div class="actions">
            <button type="submit">Salvar</button>
            <button class="secondary" id="cancel" type="button">Cancelar</button>
          </div>
        </form>
      </main>
    </section>
  `;
  document.documentElement.append(host);

  const panel = getElement<HTMLElement>("#panel");
  const error = getElement<HTMLElement>("#error");
  const form = getElement<HTMLFormElement>("#priority-form");
  let editingId: number | null = null;
  let statuses: PriorityStatus[] = [];
  let concessionaires: Concessionaire[] = [];
  let directorates: Directorate[] = [];
  let meetings: Meeting[] = [];

  function getElement<T extends Element>(selector: string): T {
    const element = shadow.querySelector<T>(selector);
    if (!element) throw new Error(`Elemento da extensão não encontrado: ${selector}`);
    return element;
  }

  function reportError(message: string): void {
    error.textContent = message;
  }

  function fillSelect<T>(
    select: HTMLSelectElement,
    items: T[],
    getValue: (item: T) => string,
    getLabel: (item: T) => string,
    includeBlank = false,
  ): void {
    select.replaceChildren();
    if (includeBlank) {
      const empty = document.createElement("option");
      empty.value = "";
      empty.textContent = "Nenhuma";
      select.append(empty);
    }
    for (const item of items) {
      const option = document.createElement("option");
      option.value = getValue(item);
      option.textContent = getLabel(item);
      select.append(option);
    }
  }

  async function loadReferenceData(): Promise<void> {
    const [statusResult, concessionaireResult, directorateResult, meetingResult] = await Promise.all([
      apiRequest<{ data: PriorityStatus[] }>("/api/statuses"),
      apiRequest<{ data: Concessionaire[] }>("/api/concessionaires"),
      apiRequest<{ data: Directorate[] }>("/api/directorates"),
      apiRequest<{ data: { data: Meeting[] } }>("/api/meetings"),
    ]);
    statuses = statusResult.data;
    concessionaires = concessionaireResult.data;
    directorates = directorateResult.data;
    meetings = meetingResult.data.data;
    fillSelect(getElement("#status"), statuses, (item) => String(item.id), (item) => item.name);
    fillSelect(getElement("#directorate"), directorates, (item) => String(item.id), (item) => `${item.acronym} - ${item.name}`, true);
    fillSelect(getElement("#concessionaires"), concessionaires.filter((item) => item.active), (item) => String(item.id), (item) => item.name);
    fillSelect(getElement("#meetings"), meetings, (item) => String(item.id), (item) => `${item.title} (${item.type})`);
  }

  async function loadPriorities(): Promise<void> {
    const result = await apiRequest<{ data: PriorityProcess[] }>("/api/priorities");
    const list = getElement<HTMLElement>("#priority-list");
    list.replaceChildren();
    for (const priority of result.data) {
      const item = document.createElement("article");
      item.className = "priority";
      const title = document.createElement("strong");
      title.textContent = `${priority.process_number} — ${priority.subject}`;
      const details = document.createElement("p");
      details.className = "muted";
      const due = priority.due_date ? ` · Prazo: ${priority.due_date}` : "";
      details.textContent = `${priority.status.name}${due}`;
      const actions = document.createElement("div");
      actions.className = "actions";
      const edit = document.createElement("button");
      edit.type = "button";
      edit.className = "secondary";
      edit.textContent = "Editar";
      edit.addEventListener("click", () => beginEdit(priority));
      const remove = document.createElement("button");
      remove.type = "button";
      remove.className = "secondary";
      remove.textContent = "Remover";
      remove.addEventListener("click", async () => {
        if (!window.confirm(`Remover ${priority.process_number} da fila de prioridade?`)) return;
        try {
          await apiRequest(`/api/priorities/${priority.id}`, "DELETE");
          await loadPriorities();
        } catch (reason: unknown) {
          reportError(reason instanceof Error ? reason.message : "Não foi possível remover o processo.");
        }
      });
      actions.append(edit, remove);
      item.append(title, details, actions);
      list.append(item);
    }
  }

  function setField(name: string, value: string): void {
    const field = form.elements.namedItem(name);
    if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement) {
      field.value = value;
    }
  }

  function setMultiSelection(name: string, values: number[]): void {
    const field = form.elements.namedItem(name);
    if (!(field instanceof HTMLSelectElement)) return;
    for (const option of Array.from(field.options)) option.selected = values.includes(Number(option.value));
  }

  function beginEdit(priority: PriorityProcess): void {
    editingId = priority.id;
    getElement<HTMLElement>("#form-title").textContent = "Editar processo prioritário";
    setField("process_number", priority.process_number);
    setField("subject", priority.subject);
    setField("description", priority.description ?? "");
    setField("responsible", priority.responsible ?? "");
    setField("responsible_management", priority.responsible_management ?? "");
    setField("responsible_collaborator", priority.responsible_collaborator ?? "");
    setField("impediments", priority.impediments ?? "");
    setField("status_id", String(priority.status_id));
    setField("due_date", priority.due_date ?? "");
    setField("justification", priority.justification ?? "");
    setField("reporting_directorate_id", priority.reporting_directorate_id === null ? "" : String(priority.reporting_directorate_id));
    setField("notes", priority.notes ?? "");
    setMultiSelection("concessionaire_ids", priority.concessionaires.map((item) => item.id));
    setMultiSelection("meeting_ids", priority.meetings.map((item) => item.id));
    form.hidden = false;
    form.scrollIntoView({ behavior: "smooth", block: "start" });
  }

  function beginCreate(process?: ProcessSearchResult): void {
    editingId = null;
    form.reset();
    getElement<HTMLElement>("#form-title").textContent = "Cadastrar processo prioritário";
    if (process) {
      setField("process_number", process.process_number);
      if (process.subject) setField("subject", process.subject);
    }
    form.hidden = false;
    form.scrollIntoView({ behavior: "smooth", block: "start" });
  }

  getElement("#toggle").addEventListener("click", async () => {
    panel.hidden = !panel.hidden;
    if (panel.hidden) return;
    reportError("");
    try {
      await loadReferenceData();
      await loadPriorities();
    } catch (reason: unknown) {
      reportError(reason instanceof Error ? reason.message : "Não foi possível carregar os dados da equipe.");
    }
  });
  getElement("#close").addEventListener("click", () => { panel.hidden = true; });
  getElement("#manage").addEventListener("click", () => { void openExtensionOptions(); });
  getElement("#cancel").addEventListener("click", () => {
    form.hidden = true;
    form.reset();
    editingId = null;
  });

  const searchForm = getElement<HTMLFormElement>("#search-form");
  const queryInput = getElement<HTMLInputElement>("#query");
  const processNumberPattern = /\b\d{5,7}\.\d{6}\/\d{4}-\d{2}\b/;
  const pageText = `${location.href} ${document.title} ${(document.body?.innerText ?? "").slice(0, 12000)}`;
  const detectedNumber = pageText.match(processNumberPattern)?.[0];
  if (detectedNumber) queryInput.value = detectedNumber;

  searchForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    reportError("");
    const results = getElement<HTMLElement>("#search-results");
    results.replaceChildren();
    try {
      const response = await apiRequest<{ data: ProcessSearchResult[] }>(
        `/api/processes/search?q=${encodeURIComponent(queryInput.value.trim())}&limit=20`,
      );
      for (const process of response.data) {
        const row = document.createElement("article");
        row.className = "result";
        const title = document.createElement("strong");
        title.textContent = `${process.process_number} — ${process.subject ?? "Processo SEI"}`;
        const add = document.createElement("button");
        add.type = "button";
        add.textContent = "Adicionar à fila";
        add.addEventListener("click", () => beginCreate(process));
        row.append(title, document.createTextNode(" "), add);
        results.append(row);
      }
      if (response.data.length === 0) results.textContent = "Nenhum processo encontrado.";
    } catch (reason: unknown) {
      reportError(reason instanceof Error ? reason.message : "Não foi possível pesquisar no SEI.");
    }
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    reportError("");
    const selectedIds = (name: string): number[] => {
      const field = form.elements.namedItem(name);
      if (!(field instanceof HTMLSelectElement)) return [];
      return Array.from(field.selectedOptions).map((option) => Number(option.value));
    };
    const value = (name: string): string => {
      const field = form.elements.namedItem(name);
      return field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement
        ? field.value.trim()
        : "";
    };
    const nullable = (name: string): string | null => value(name) || null;
    const body = {
      process_number: value("process_number"),
      subject: value("subject"),
      description: nullable("description"),
      responsible: nullable("responsible"),
      responsible_management: nullable("responsible_management"),
      responsible_collaborator: nullable("responsible_collaborator"),
      impediments: nullable("impediments"),
      status_id: Number(value("status_id")),
      justification: nullable("justification"),
      due_date: nullable("due_date"),
      reporting_directorate_id: value("reporting_directorate_id") ? Number(value("reporting_directorate_id")) : null,
      concessionaire_ids: selectedIds("concessionaire_ids"),
      meeting_ids: selectedIds("meeting_ids"),
      notes: nullable("notes"),
    };

    try {
      if (editingId === null) {
        await apiRequest("/api/priorities", "POST", body);
      } else {
        await apiRequest(`/api/priorities/${editingId}`, "PUT", body);
      }
      form.hidden = true;
      form.reset();
      editingId = null;
      await loadPriorities();
    } catch (reason: unknown) {
      reportError(reason instanceof Error ? reason.message : "Não foi possível salvar o processo.");
    }
  });
}

