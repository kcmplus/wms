export const roleNames = {
  operator: '仓管员',
  supervisor: '仓库主管',
  owner_viewer: '货主只读',
  admin: '系统管理员',
}

export type StaffRole = Exclude<keyof typeof roleNames, 'admin'>
export interface Grant { warehouse_id: number; owner_id: number; role: StaffRole }
export interface Workspace {
  warehouse_id: number; owner_id: number; warehouse_name: string; owner_name: string
  roles: (keyof typeof roleNames)[]; can_operate: boolean; can_approve: boolean
}
export interface Staff { id: number; name: string; email: string; is_admin: boolean }
export interface Account extends Staff { active: boolean; access_revision: number; grants: Grant[] }
export interface Session { user: Staff; workspaces: Workspace[] }

export class ApiError extends Error {
  constructor(public status: number, message: string) { super(message) }
}

export async function csrfCookie() {
  const response = await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
  if (!response.ok) throw new Error('登录服务暂时无法连接')
}

export async function request<T>(path: string, method = 'GET', body?: unknown): Promise<T> {
  const token = document.cookie.split('; ').find(cookie => cookie.startsWith('XSRF-TOKEN='))?.slice(11)
  const response = await fetch('/api/v1/' + path, {
    method, credentials: 'same-origin', cache: 'no-store',
    headers: {
      Accept: 'application/json', 'Content-Type': 'application/json',
      ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  })
  if (!response.ok) {
    const data = await response.json().catch(() => ({}))
    if (path !== 'login' && (response.status === 401 || response.status === 419)) {
      window.dispatchEvent(new Event('staff-session-ended'))
    }
    const fieldError = Object.values(data.errors ?? {}).flat()[0]
    const message = response.status === 429 ? '尝试次数较多，请稍后再试' :
      response.status === 419 ? '页面会话已过期，请重新登录' :
      response.status >= 500 ? '服务暂时不可用' : String(fieldError || data.message || '请求失败')
    throw new ApiError(response.status, message)
  }
  return response.status === 204 ? undefined as T : response.json()
}

export function pairKey(pair: { warehouse_id: number; owner_id: number }) {
  return pair.warehouse_id + '/' + pair.owner_id
}
