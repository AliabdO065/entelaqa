export async function examPost(url: string, data: unknown) {
  const token =
    document.cookie
      .split('; ')
      .find((s) => s.startsWith('XSRF-TOKEN='))
      ?.slice(11) ?? '';
  const response = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-XSRF-TOKEN': decodeURIComponent(token),
    },
    body: JSON.stringify(data),
  });
  const payload = response.headers.get('content-type')?.includes('application/json')
    ? await response.json()
    : null;
  if (!response.ok)
    throw new Error(
      Object.values(payload?.errors ?? {})
        .flat()
        .join(' ') ||
        (response.status === 409 ? payload?.message : '') ||
        '',
    );
  return payload;
}
