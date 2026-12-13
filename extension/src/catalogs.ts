import {
  apiRequest,
  type AuditEntry,
  type Concessionaire,
  type Directorate,
  type Meeting,
  type PriorityProcess,
  type PriorityStatus,
  type Team,
} from "./api.ts";

type MessageWriter = (text: string, isError?: boolean) => void;
type ProcessSummary = Pick<PriorityProcess, "id" | "process_number" | "subject">;

let activeRole: Team["role"] = "member";
let concessionaireId: number | null = null;
let directorateId: number | null = null;
let statusId: number | null = null;
let meetingId: number | null = null;
let initialized = false;
let showMessage: MessageWriter = () => undefined;

function element<T extends HTMLElement = HTMLElement>(selector: string): T {
  const result = document.querySelector<T>(selector);
  if (!result) throw new Error(`Campo não encontrado: ${selector}`);
  return result;
}

function inputValue(selector: string): string {
  const field = element<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>(selector);
  return field.value.trim();
}

function setValue(selector: string, value: string): void {
  element<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>(selector).value = value;
}

function setSelectedValues(selector: string, values: number[]): void {
  const field = element<HTMLSelectElement>(selector);
  for (const option of Array.from(field.options)) option.selected = values.includes(Number(option.value));
}

function selectedValues(selector: string): number[] {
  return Array.from(element<HTMLSelectElement>(selector).selectedOptions).map((option) => Number(option.value));
}

function makeButton(label: string, action: () => void, className = "secondary"): HTMLButtonElement {
  const result = document.createElement("button");
  result.type = "button";
  result.className = className;
  result.textContent = label;
  result.addEventListener("click", action);
  return result;
}

function clearList(selector: string): HTMLUListElement {
  const list = element<HTMLUListElement>(selector);
  list.replaceChildren();
  return list;
}

function addListItem(list: HTMLUListElement, text: string, actions: HTMLButtonElement[] = []): void {
  const item = document.createElement("li");
  item.append(document.createTextNode(text));
  if (actions.length > 0) {
    const wrapper = document.createElement("span");
    wrapper.className = "list-actions";
    wrapper.append(...actions);
    item.append(wrapper);
  }
  list.append(item);
}

function showFailure(error: unknown): void {
  showMessage(error instanceof Error ? error.message : "Não foi possível concluir a operação.", true);
}

async function perform(action: () => Promise<void>): Promise<void> {
  try {
    await action();
  } catch (error: unknown) {
    showFailure(error);
  }
}

function resetForm(formSelector: string): void {
  const form = element<HTMLFormElement>(formSelector);
  form.reset();
  const hidden = form.querySelector<HTMLInputElement>('input[type="hidden"]');
  if (hidden) hidden.value = "";
}

function setupForms(): void {
  element<HTMLFormElement>("#concessionaire-form").addEventListener("submit", (event) => {
    event.preventDefault();
    void perform(async () => {
      const body = {
        name: inputValue("#concessionaire-name"),
        acronym: inputValue("#concessionaire-acronym"),
        cnpj: inputValue("#concessionaire-cnpj"),
        active: element<HTMLInputElement>("#concessionaire-active").checked,
      };
      if (concessionaireId === null) {
        await apiRequest("/api/concessionaires", "POST", body);
      } else {
        await apiRequest(`/api/concessionaires/${concessionaireId}`, "PATCH", body);
      }
      concessionaireId = null;
      resetForm("#concessionaire-form");
      element("#concessionaire-cancel").hidden = true;
      await reloadConcessionaires();
      showMessage("Concessionária salva.");
    });
  });
  element("#concessionaire-cancel").addEventListener("click", () => {
    concessionaireId = null;
    resetForm("#concessionaire-form");
    element("#concessionaire-cancel").hidden = true;
  });

  element<HTMLFormElement>("#directorate-form").addEventListener("submit", (event) => {
    event.preventDefault();
    void perform(async () => {
      const advisors = inputValue("#directorate-advisors")
        .split(/\r?\n/)
        .map((name) => name.trim())
        .filter((name) => name.length > 0);
      const body = {
        acronym: inputValue("#directorate-acronym"),
        name: inputValue("#directorate-name"),
        advisors,
      };
      if (directorateId === null) {
        await apiRequest("/api/directorates", "POST", body);
      } else {
        await apiRequest(`/api/directorates/${directorateId}`, "PATCH", body);
      }
      directorateId = null;
      resetForm("#directorate-form");
      element("#directorate-cancel").hidden = true;
      await reloadDirectorates();
      showMessage("Diretoria relatora salva.");
    });
  });
  element("#directorate-cancel").addEventListener("click", () => {
    directorateId = null;
    resetForm("#directorate-form");
    element("#directorate-cancel").hidden = true;
  });

  element<HTMLFormElement>("#status-form").addEventListener("submit", (event) => {
    event.preventDefault();
    void perform(async () => {
      const body = {
        name: inputValue("#status-name"),
        is_closed: element<HTMLInputElement>("#status-closed").checked,
      };
      if (statusId === null) {
        await apiRequest("/api/statuses", "POST", body);
      } else {
        await apiRequest(`/api/statuses/${statusId}`, "PATCH", body);
      }
      statusId = null;
      resetForm("#status-form");
      element("#status-cancel").hidden = true;
      await reloadStatuses();
      showMessage("Situação salva.");
    });
  });
  element("#status-cancel").addEventListener("click", () => {
    statusId = null;
    resetForm("#status-form");
    element("#status-cancel").hidden = true;
  });

  element<HTMLFormElement>("#meeting-form").addEventListener("submit", (event) => {
    event.preventDefault();
    void perform(async () => {
      const meetingAt = inputValue("#meeting-at");
      const body = {
        type: inputValue("#meeting-type"),
        meeting_at: new Date(meetingAt).toISOString(),
        title: inputValue("#meeting-title"),
        agenda: inputValue("#meeting-agenda") || null,
        status: inputValue("#meeting-status"),
        notes: inputValue("#meeting-notes") || null,
        process_ids: selectedValues("#meeting-processes"),
      };
      if (meetingId === null) {
        await apiRequest("/api/meetings", "POST", body);
      } else {
        await apiRequest(`/api/meetings/${meetingId}`, "PATCH", body);
      }
      meetingId = null;
      resetForm("#meeting-form");
      element("#meeting-cancel").hidden = true;
      await reloadMeetings();
      showMessage("Reunião salva.");
    });
  });
  element("#meeting-cancel").addEventListener("click", () => {
    meetingId = null;
    resetForm("#meeting-form");
    element("#meeting-cancel").hidden = true;
  });

  element<HTMLFormElement>("#member-form").addEventListener("submit", (event) => {
    event.preventDefault();
    void perform(async () => {
      const teamSelect = element<HTMLSelectElement>("#team");
      const body = {
        name: inputValue("#member-name"),
        email: inputValue("#member-email"),
        password: element<HTMLInputElement>("#member-password").value,
        role: inputValue("#member-role"),
      };
      await apiRequest(`/api/teams/${Number(teamSelect.value)}/members`, "POST", body);
      resetForm("#member-form");
      showMessage("Pessoa adicionada à equipe.");
    });
  });
}

async function reloadConcessionaires(): Promise<void> {
  const result = await apiRequest<{ data: Concessionaire[] }>("/api/concessionaires");
  const list = clearList("#concessionaire-list");
  for (const item of result.data) {
    const edit = makeButton("Editar", () => {
      concessionaireId = item.id;
      setValue("#concessionaire-name", item.name);
      setValue("#concessionaire-acronym", item.acronym);
      setValue("#concessionaire-cnpj", item.cnpj);
      element<HTMLInputElement>("#concessionaire-active").checked = item.active;
      element("#concessionaire-cancel").hidden = false;
    });
    const toggle = makeButton(item.active ? "Desativar" : "Ativar", () => {
      void perform(async () => {
        await apiRequest(`/api/concessionaires/${item.id}`, "PATCH", { active: !item.active });
        await reloadConcessionaires();
      });
    });
    const remove = makeButton("Excluir", () => {
      void perform(async () => {
        if (!window.confirm(`Excluir a concessionária ${item.name}?`)) return;
        await apiRequest(`/api/concessionaires/${item.id}`, "DELETE");
        await reloadConcessionaires();
      });
    });
    addListItem(list, `${item.acronym} — ${item.name} (${item.active ? "ativa" : "inativa"})`, [edit, toggle, remove]);
  }
}

async function reloadDirectorates(): Promise<void> {
  const result = await apiRequest<{ data: Directorate[] }>("/api/directorates");
  const list = clearList("#directorate-list");
  for (const item of result.data) {
    const edit = makeButton("Editar", () => {
      directorateId = item.id;
      setValue("#directorate-acronym", item.acronym);
      setValue("#directorate-name", item.name);
      setValue("#directorate-advisors", item.advisors.map((advisor) => advisor.name).join("\n"));
      element("#directorate-cancel").hidden = false;
    });
    const remove = makeButton("Excluir", () => {
      void perform(async () => {
        if (!window.confirm(`Excluir a diretoria ${item.acronym}?`)) return;
        await apiRequest(`/api/directorates/${item.id}`, "DELETE");
        await reloadDirectorates();
      });
    });
    const advisors = item.advisors.map((advisor) => advisor.name).join(", ");
    addListItem(list, `${item.acronym} — ${item.name}${advisors ? ` · Assessores: ${advisors}` : ""}`, [edit, remove]);
  }
}

async function reloadStatuses(): Promise<void> {
  const result = await apiRequest<{ data: PriorityStatus[] }>("/api/statuses");
  const list = clearList("#status-list");
  for (const item of result.data) {
    const actions = activeRole === "member" ? [] : [
      makeButton("Editar", () => {
        statusId = item.id;
        setValue("#status-name", item.name);
        element<HTMLInputElement>("#status-closed").checked = item.is_closed;
        element("#status-cancel").hidden = false;
      }),
      makeButton("Excluir", () => {
        void perform(async () => {
          if (!window.confirm(`Excluir a situação ${item.name}?`)) return;
          await apiRequest(`/api/statuses/${item.id}`, "DELETE");
          await reloadStatuses();
        });
      }),
    ];
    addListItem(list, `${item.name}${item.is_closed ? " (encerrada)" : ""}`, actions);
  }
}

async function reloadMeetings(): Promise<void> {
  const [meetingResult, priorityResult] = await Promise.all([
    apiRequest<{ data: { data: Meeting[] } }>("/api/meetings"),
    apiRequest<{ data: PriorityProcess[] }>("/api/priorities"),
  ]);
  const meetings = meetingResult.data.data;
  const priorities: ProcessSummary[] = priorityResult.data;
  const processSelect = element<HTMLSelectElement>("#meeting-processes");
  processSelect.replaceChildren();
  for (const process of priorities) {
    const option = document.createElement("option");
    option.value = String(process.id);
    option.textContent = `${process.process_number} — ${process.subject}`;
    processSelect.append(option);
  }

  const list = clearList("#meeting-list");
  for (const item of meetings) {
    const edit = makeButton("Editar", () => {
      meetingId = item.id;
      setValue("#meeting-type", item.type);
      const date = new Date(item.meeting_at);
      date.setMinutes(date.getMinutes() - date.getTimezoneOffset());
      setValue("#meeting-at", date.toISOString().slice(0, 16));
      setValue("#meeting-title", item.title);
      setValue("#meeting-agenda", item.agenda ?? "");
      setValue("#meeting-status", item.status);
      setValue("#meeting-notes", item.notes ?? "");
      setSelectedValues("#meeting-processes", (item.priorities ?? []).map((process) => process.id));
      element("#meeting-cancel").hidden = false;
    });
    const remove = makeButton("Excluir", () => {
      void perform(async () => {
        if (!window.confirm(`Excluir a reunião ${item.title}?`)) return;
        await apiRequest(`/api/meetings/${item.id}`, "DELETE");
        await reloadMeetings();
      });
    });
    addListItem(list, `${item.title} — ${new Date(item.meeting_at).toLocaleString("pt-BR")} (${item.type}, ${item.status})`, [edit, remove]);
  }
}

async function reloadAudit(): Promise<void> {
  const result = await apiRequest<{ data: AuditEntry[] }>("/api/audit");
  const list = clearList("#audit-list");
  for (const item of result.data) {
    const changes = item.changes ? ` — ${JSON.stringify(item.changes)}` : "";
    const actor = item.user?.name ?? "Conta removida";
    addListItem(list, `${new Date(item.created_at).toLocaleString("pt-BR")} · ${actor} · ${item.action} ${item.auditable_type}${changes}`);
  }
}

export async function initializeCatalogManagement(
  role: Team["role"],
  notify: MessageWriter,
): Promise<void> {
  activeRole = role;
  showMessage = notify;
  element("#management-section").hidden = false;
  element("#team-members-section").hidden = role === "member";
  element<HTMLSelectElement>("#member-role").querySelector<HTMLOptionElement>('option[value="admin"]')!.hidden = role !== "owner";
  for (const selector of ["#status-name", "#status-closed", "#status-form button[type=submit]"]) {
    element<HTMLInputElement | HTMLButtonElement>(selector).disabled = role === "member";
  }
  if (!initialized) {
    setupForms();
    initialized = true;
  }
  await Promise.all([
    reloadConcessionaires(),
    reloadDirectorates(),
    reloadStatuses(),
    reloadMeetings(),
    reloadAudit(),
  ]);
}

export function clearCatalogManagement(): void {
  element("#management-section").hidden = true;
}

