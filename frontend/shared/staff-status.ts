export interface StaffStatus {
  service: 'qinghe-wms'
  surface: 'staff'
  status: 'ok'
}

export async function getStaffStatus(): Promise<StaffStatus> {
  const controller = new AbortController()
  const timeout = window.setTimeout(() => controller.abort(), 8000)

  try {
    const response = await fetch('/api/v1/status', {
      headers: { Accept: 'application/json' },
      cache: 'no-store',
      signal: controller.signal,
    })
    if (!response.ok) throw new Error('作业接口请求失败')
    const body = await response.json()
    if (body.service !== 'qinghe-wms' || body.surface !== 'staff' || body.status !== 'ok') {
      throw new Error('作业接口响应不匹配')
    }
    return body
  } finally {
    clearTimeout(timeout)
  }
}
