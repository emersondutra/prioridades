import type { ApiMethod, AlertPreference, DeadlineAlert } from "./api.ts";

interface ApiRequestMessage {
  type: "api-request";
  path: string;
  method: ApiMethod;
  body?: unknown;
}

function isApiRequestMessage(message: unknown): message is ApiRequestMessage {
  if (typeof message !== "object" || message === null) return false;
  const candidate = message as Record<string, unknown>;
  return candidate.type === "api-request"
    && typeof candidate.path === "string"
    && typeof candidate.method === "string"
    && ["GET", "POST", "PUT", "PATCH", "DELETE"].includes(candidate.method);
}

function describeError(error: unknown): string {
  return error instanceof Error ? error.message : "Erro desconhecido na comunicação com a API.";
}

async function performApiRequest(message: ApiRequestMessage): Promise<unknown> {
  if (!message.path.startsWith("/api/") || message.path.includes("..")) {
    throw new Error("Caminho de API inválido.");
  }

  const settings = await chrome.storage.local.get(["apiBaseUrl", "token", "teamId"]);
  if (typeof settings.apiBaseUrl !== "string") {
    throw new Error("Configure o endereço da API nas opções da extensão.");
  }

  const base = new URL(settings.apiBaseUrl);
  if (base.protocol !== "https:" && base.hostname !== "localhost" && base.hostname !== "127.0.0.1") {
    throw new Error("A API deve usar HTTPS, exceto no desenvolvimento local.");
  }
  const url = new URL(message.path, `${base.origin}/`);
  if (url.origin !== base.origin) throw new Error("A solicitação saiu do domínio configurado.");

  const hasPermission = await chrome.permissions.contains({ origins: [`${base.origin}/*`] });
  if (!hasPermission) throw new Error("A extensão não tem permissão para acessar o domínio da API.");

  const headers = new Headers({ Accept: "application/json" });
  if (message.body !== undefined) headers.set("Content-Type", "application/json");
  if (message.path !== "/api/auth/login" && typeof settings.token === "string") {
    headers.set("Authorization", `Bearer ${settings.token}`);
  }
  if (message.path.startsWith("/api/") && !message.path.startsWith("/api/auth/") && typeof settings.teamId === "number") {
    headers.set("X-Team-Id", String(settings.teamId));
  }

  const response = await fetch(url, {
    method: message.method,
    headers,
    body: message.body === undefined ? undefined : JSON.stringify(message.body),
  });
  let payload: unknown;
  try {
    payload = await response.json();
  } catch {
    throw new Error(`A API retornou uma resposta inválida (HTTP ${response.status}).`);
  }

  if (!response.ok) {
    const record = typeof payload === "object" && payload !== null
      ? payload as Record<string, unknown>
      : {};
    throw new Error(typeof record.message === "string"
      ? record.message
      : `Falha na API (HTTP ${response.status}).`);
  }
  return payload;
}

chrome.runtime.onMessage.addListener((message: unknown, sender, sendResponse) => {
  if (sender.id !== chrome.runtime.id) return;
  if (typeof message === "object" && message !== null && "type" in message && message.type === "open-options") {
    void chrome.runtime.openOptionsPage().then(
      () => sendResponse({ ok: true }),
      (error: unknown) => sendResponse({ ok: false, message: describeError(error) }),
    );
    return true;
  }
  if (!isApiRequestMessage(message)) return;

  void performApiRequest(message).then(
    (data) => sendResponse({ ok: true, data }),
    (error: unknown) => sendResponse({ ok: false, message: describeError(error) }),
  );
  return true;
});

chrome.runtime.onInstalled.addListener(() => {
  chrome.alarms.create("deadline-alerts", { delayInMinutes: 1, periodInMinutes: 60 });
});

chrome.runtime.onStartup.addListener(() => {
  chrome.alarms.create("deadline-alerts", { delayInMinutes: 1, periodInMinutes: 60 });
});

chrome.alarms.onAlarm.addListener((alarm) => {
  if (alarm.name !== "deadline-alerts") return;
  void checkDeadlineAlerts();
});

async function checkDeadlineAlerts(): Promise<void> {
  const settings = await chrome.storage.local.get(["token", "teamId"]);
  if (typeof settings.token !== "string" || typeof settings.teamId !== "number") return;

  try {
    const [alertsPayload, preferencePayload] = await Promise.all([
      performApiRequest({ type: "api-request", path: "/api/alerts", method: "GET" }),
      performApiRequest({ type: "api-request", path: "/api/alerts/preferences", method: "GET" }),
    ]);
    const alerts = readAlerts(alertsPayload);
    const preference = readPreference(preferencePayload);
    if (!preference.enabled) return;

    for (const alert of alerts) {
      await chrome.notifications.create(`deadline-${alert.id}`, {
        type: "basic",
        iconUrl: chrome.runtime.getURL("notification.png"),
        title: "Prazo de processo prioritário",
        message: alert.message,
        priority: 1,
      });
      await performApiRequest({ type: "api-request", path: `/api/alerts/${alert.id}/read`, method: "PATCH" });
    }
  } catch (error: unknown) {
    console.error("Falha ao verificar avisos de prazo:", describeError(error));
  }
}

function readAlerts(payload: unknown): DeadlineAlert[] {
  if (typeof payload !== "object" || payload === null || !("data" in payload) || !Array.isArray(payload.data)) {
    throw new Error("A resposta de avisos da API está inválida.");
  }
  const result: DeadlineAlert[] = [];
  for (const item of payload.data) {
    if (typeof item !== "object" || item === null || !("id" in item) || !("message" in item)
      || typeof item.id !== "number" || typeof item.message !== "string") {
      throw new Error("Um aviso retornado pela API está inválido.");
    }
    result.push({ id: item.id, message: item.message });
  }
  return result;
}

function readPreference(payload: unknown): AlertPreference {
  if (typeof payload !== "object" || payload === null || !("data" in payload)
    || typeof payload.data !== "object" || payload.data === null
    || !("enabled" in payload.data) || !("lead_days" in payload.data) || !("frequency_hours" in payload.data)
    || typeof payload.data.enabled !== "boolean"
    || typeof payload.data.lead_days !== "number"
    || typeof payload.data.frequency_hours !== "number") {
    throw new Error("As preferências de prazo retornadas pela API são inválidas.");
  }
  return {
    enabled: payload.data.enabled,
    lead_days: payload.data.lead_days,
    frequency_hours: payload.data.frequency_hours,
  };
}

chrome.action.onClicked.addListener(async (tab) => {
  if (!tab.id || !tab.url) return;

  let pageUrl: URL;
  try {
    pageUrl = new URL(tab.url);
  } catch {
    await chrome.runtime.openOptionsPage();
    return;
  }

  const isSeiPage = /(^|\/)sei(\/|$)/i.test(pageUrl.pathname)
    || pageUrl.hostname.split(".").includes("sei");
  if (!["http:", "https:"].includes(pageUrl.protocol) || !isSeiPage) {
    await chrome.runtime.openOptionsPage();
    return;
  }

  try {
    const settings = await chrome.storage.local.get(["token", "apiBaseUrl", "teamId"]);
    if (typeof settings.token !== "string" || typeof settings.apiBaseUrl !== "string" || typeof settings.teamId !== "number") {
      await chrome.runtime.openOptionsPage();
      return;
    }
    await chrome.scripting.executeScript({
      target: { tabId: tab.id },
      files: ["content.js"],
    });
  } catch (error: unknown) {
    console.error("Não foi possível abrir o painel no SEI:", describeError(error));
    await chrome.notifications.create("extension-error", {
      type: "basic",
      iconUrl: chrome.runtime.getURL("notification.png"),
      title: "Prioridades SEI",
      message: describeError(error),
    });
  }
});

