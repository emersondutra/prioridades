export type ApiMethod = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

interface ApiMessage {
  type: "api-request";
  path: string;
  method: ApiMethod;
  body?: unknown;
}

interface ApiMessageResponse<T> {
  ok: boolean;
  data?: T;
  message?: string;
}

interface ExtensionActionResponse {
  ok: boolean;
  message?: string;
}

export interface Team {
  id: number;
  name: string;
  role: "owner" | "admin" | "member";
}

export interface ProcessSearchResult {
  sei_id: string;
  process_number: string;
  subject: string | null;
}

export interface PriorityStatus {
  id: number;
  name: string;
  slug: string;
  is_closed: boolean;
}

export interface Concessionaire {
  id: number;
  name: string;
  acronym: string;
  cnpj: string;
  active: boolean;
}

export interface Advisor {
  id: number;
  name: string;
}

export interface Directorate {
  id: number;
  acronym: string;
  name: string;
  advisors: Advisor[];
}

export interface Meeting {
  id: number;
  type: "publica" | "administrativa" | "eletronica";
  meeting_at: string;
  title: string;
  agenda: string | null;
  status: "agendada" | "realizada" | "cancelada";
  notes: string | null;
  priorities?: Array<Pick<PriorityProcess, "id" | "process_number" | "subject">>;
}

export interface AuditEntry {
  id: number;
  auditable_type: string;
  action: string;
  changes: Record<string, unknown> | null;
  created_at: string;
  user: { id: number; name: string } | null;
}

export interface PriorityProcess {
  id: number;
  process_number: string;
  subject: string;
  description: string | null;
  responsible: string | null;
  responsible_management: string | null;
  responsible_collaborator: string | null;
  impediments: string | null;
  status_id: number;
  status: PriorityStatus;
  justification: string | null;
  due_date: string | null;
  notes: string | null;
  reporting_directorate_id: number | null;
  directorate: Directorate | null;
  concessionaires: Concessionaire[];
  meetings: Meeting[];
}

export interface AlertPreference {
  enabled: boolean;
  lead_days: number;
  frequency_hours: number;
}

export interface DeadlineAlert {
  id: number;
  message: string;
}

export async function apiRequest<T>(
  path: string,
  method: ApiMethod = "GET",
  body?: unknown,
): Promise<T> {
  const message: ApiMessage = { type: "api-request", path, method };
  if (body !== undefined) message.body = body;

  const response = (await chrome.runtime.sendMessage(message)) as ApiMessageResponse<T>;
  if (!response.ok) {
    throw new Error(response.message || "Não foi possível concluir a solicitação.");
  }
  if (response.data === undefined) throw new Error("A API não retornou os dados esperados.");
  return response.data;
}

export async function openExtensionOptions(): Promise<void> {
  const response = (await chrome.runtime.sendMessage({ type: "open-options" })) as ExtensionActionResponse;
  if (!response.ok) throw new Error(response.message || "Não foi possível abrir as opções.");
}

