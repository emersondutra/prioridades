import {
  apiRequest,
  type AlertPreference,
  type Team,
} from "./api.ts";
import { clearCatalogManagement, initializeCatalogManagement } from "./catalogs.ts";

const form = document.querySelector<HTMLFormElement>("#login-form");
const apiUrlInput = document.querySelector<HTMLInputElement>("#api-url");
const emailInput = document.querySelector<HTMLInputElement>("#email");
const passwordInput = document.querySelector<HTMLInputElement>("#password");
const teamSection = document.querySelector<HTMLElement>("#team-section");
const teamSelect = document.querySelector<HTMLSelectElement>("#team");
const message = document.querySelector<HTMLElement>("#message");
const logoutButton = document.querySelector<HTMLButtonElement>("#logout");
const managementSection = document.querySelector<HTMLElement>("#management-section");
const passwordSection = document.querySelector<HTMLElement>("#password-section");
let availableTeams: Team[] = [];

function showMessage(text: string, isError = false): void {
  if (!message) return;
  message.textContent = text;
  message.style.color = isError ? "#a02020" : "#126b38";
}

function validApiUrl(value: string): URL {
  const parsed = new URL(value.trim());
  const local = parsed.hostname === "localhost" || parsed.hostname === "127.0.0.1";
  if ((parsed.protocol !== "https:" && !(local && parsed.protocol === "http:")) || parsed.pathname !== "/") {
    throw new Error("Use um endereço HTTPS sem caminho adicional (por exemplo, https://api.instituicao.gov.br).");
  }
  return parsed;
}

async function requestApiPermission(apiUrl: URL): Promise<boolean> {
  return chrome.permissions.request({ origins: [`${apiUrl.origin}/*`] });
}

async function loadTeams(teams: Team[], selectedTeamId?: number): Promise<void> {
  if (!teamSelect || !teamSection) return;
  teamSelect.replaceChildren();
  for (const team of teams) {
    const option = document.createElement("option");
    option.value = String(team.id);
    option.textContent = `${team.name} (${team.role})`;
    teamSelect.append(option);
  }
  availableTeams = teams;
  teamSection.hidden = teams.length === 0;
  if (logoutButton) logoutButton.hidden = teams.length === 0;
  if (passwordSection) passwordSection.hidden = teams.length === 0;
  if (selectedTeamId && teams.some((team) => team.id === selectedTeamId)) {
    teamSelect.value = String(selectedTeamId);
  }
  if (teams.length === 0) showMessage("Sua conta ainda não tem uma equipe. Peça ao administrador para adicioná-la.", true);
}

async function selectTeam(): Promise<void> {
  if (!teamSelect?.value) return;
  const teamId = Number(teamSelect.value);
  const team = availableTeams.find((item) => item.id === teamId);
  if (!team) throw new Error("A equipe selecionada não está disponível para sua conta.");
  await chrome.storage.local.set({ teamId });
  await loadPreferences();
  await initializeCatalogManagement(team.role, showMessage);
}

async function loadPreferences(): Promise<void> {
  if (!teamSelect?.value) return;
  try {
    const result = await apiRequest<{ data: AlertPreference }>("/api/alerts/preferences");
    const enabled = document.querySelector<HTMLInputElement>("#alerts-enabled");
    const leadDays = document.querySelector<HTMLInputElement>("#lead-days");
    const frequencyHours = document.querySelector<HTMLInputElement>("#frequency-hours");
    if (enabled) enabled.checked = result.data.enabled;
    if (leadDays) leadDays.value = String(result.data.lead_days);
    if (frequencyHours) frequencyHours.value = String(result.data.frequency_hours);
  } catch (error: unknown) {
    showMessage(error instanceof Error ? error.message : "Não foi possível carregar as preferências.", true);
  }
}

form?.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (!apiUrlInput || !emailInput || !passwordInput) return;

  try {
    const apiUrl = validApiUrl(apiUrlInput.value);
    const granted = await requestApiPermission(apiUrl);
    if (!granted) throw new Error("Permissão para acessar a API não concedida.");
    await chrome.storage.local.set({ apiBaseUrl: apiUrl.origin });

    const result = await apiRequest<{ token: string; teams: Team[] }>("/api/auth/login", "POST", {
      email: emailInput.value.trim(),
      password: passwordInput.value,
    });
    const previous = await chrome.storage.local.get("teamId");
    await chrome.storage.local.set({ token: result.token, teams: result.teams });
    passwordInput.value = "";
    await loadTeams(result.teams, typeof previous.teamId === "number" ? previous.teamId : undefined);
    showMessage("Conectado. Selecione sua equipe e salve.");
    if (result.teams.length > 0) {
      await selectTeam();
    }
  } catch (error: unknown) {
    showMessage(error instanceof Error ? error.message : "Não foi possível entrar.", true);
  }
});

document.querySelector("#save-team")?.addEventListener("click", async () => {
  try {
    await selectTeam();
    showMessage("Equipe salva.");
  } catch (error: unknown) {
    showMessage(error instanceof Error ? error.message : "Não foi possível selecionar a equipe.", true);
  }
});

teamSelect?.addEventListener("change", async () => {
  try {
    await selectTeam();
  } catch (error: unknown) {
    showMessage(error instanceof Error ? error.message : "Não foi possível selecionar a equipe.", true);
  }
});

document.querySelector("#save-alerts")?.addEventListener("click", async () => {
  const enabled = document.querySelector<HTMLInputElement>("#alerts-enabled");
  const leadDays = document.querySelector<HTMLInputElement>("#lead-days");
  const frequencyHours = document.querySelector<HTMLInputElement>("#frequency-hours");
  if (!enabled || !leadDays || !frequencyHours) return;

  try {
    await apiRequest("/api/alerts/preferences", "PUT", {
      enabled: enabled.checked,
      lead_days: Number(leadDays.value),
      frequency_hours: Number(frequencyHours.value),
    });
    showMessage("Preferências de prazo salvas.");
  } catch (error: unknown) {
    showMessage(error instanceof Error ? error.message : "Não foi possível salvar as preferências.", true);
  }
});

document.querySelector<HTMLFormElement>("#password-form")?.addEventListener("submit", async (event) => {
  event.preventDefault();
  const currentPassword = document.querySelector<HTMLInputElement>("#current-password");
  const newPassword = document.querySelector<HTMLInputElement>("#new-password");
  const confirmation = document.querySelector<HTMLInputElement>("#new-password-confirmation");
  if (!currentPassword || !newPassword || !confirmation) return;

  try {
    await apiRequest("/api/auth/password", "PUT", {
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: confirmation.value,
    });
    await chrome.storage.local.remove(["token", "teamId", "teams"]);
    currentPassword.value = "";
    newPassword.value = "";
    confirmation.value = "";
    if (teamSection) teamSection.hidden = true;
    if (managementSection) managementSection.hidden = true;
    if (logoutButton) logoutButton.hidden = true;
    if (passwordSection) passwordSection.hidden = true;
    showMessage("Senha alterada. Entre novamente com a nova senha.");
  } catch (error: unknown) {
    showMessage(error instanceof Error ? error.message : "Não foi possível alterar a senha.", true);
  }
});

logoutButton?.addEventListener("click", async () => {
  try {
    await apiRequest("/api/auth/logout", "POST");
    await chrome.storage.local.remove(["token", "teamId", "teams"]);
    if (teamSection) teamSection.hidden = true;
    if (managementSection) managementSection.hidden = true;
    if (passwordSection) passwordSection.hidden = true;
    logoutButton.hidden = true;
    clearCatalogManagement();
    showMessage("Sessão encerrada.");
  } catch (error: unknown) {
    showMessage(error instanceof Error ? error.message : "Não foi possível encerrar a sessão.", true);
  }
});

async function restoreSettings(): Promise<void> {
  if (!apiUrlInput) return;
  const settings = await chrome.storage.local.get(["apiBaseUrl", "token", "teamId", "teams"]);
  if (typeof settings.apiBaseUrl === "string") apiUrlInput.value = settings.apiBaseUrl;
  if (typeof settings.token !== "string" || !Array.isArray(settings.teams)) return;

  const teams = settings.teams as Team[];
  await loadTeams(teams, typeof settings.teamId === "number" ? settings.teamId : undefined);
  if (teams.length > 0) {
    try {
      const current = await apiRequest<{ teams: Team[] }>("/api/auth/me");
      await loadTeams(current.teams, typeof settings.teamId === "number" ? settings.teamId : undefined);
      await selectTeam();
      showMessage("Sessão ativa.");
    } catch (error: unknown) {
      showMessage(error instanceof Error ? error.message : "A sessão expirou; entre novamente.", true);
    }
  }
}

void restoreSettings();

