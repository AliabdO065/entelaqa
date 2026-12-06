export async function submitManagement(url: string, body: FormData) {
  const cookie = document.cookie
    .split('; ')
    .find((part) => part.startsWith('XSRF-TOKEN='))
    ?.slice('XSRF-TOKEN='.length);
  const response = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie ?? '') },
    body,
  });
  const payload = response.headers.get('content-type')?.includes('application/json')
    ? await response.json()
    : null;
  if (!response.ok)
    return {
      ok: false as const,
      errors: (payload?.errors ??
        (response.status === 409 && payload?.message
          ? { record: [String(payload.message)] }
          : undefined)) as Record<string, string[]> | undefined,
    };
  return { ok: true as const, payload };
}
