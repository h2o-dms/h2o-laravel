const csrfToken = (): string => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export class HttpError extends Error {
    constructor(public status: number, public data: Record<string, unknown>) {
        super(typeof data.message === 'string' ? data.message : 'The request could not be completed.');
    }
}

export async function http<T>(url: string, options: RequestInit = {}): Promise<T> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    headers.set('X-Requested-With', 'XMLHttpRequest');
    headers.set('X-CSRF-TOKEN', csrfToken());

    if (options.body && !(options.body instanceof FormData)) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(url, { ...options, headers, credentials: 'same-origin' });
    const data = response.status === 204 ? {} : await response.json();

    if (!response.ok) {
        throw new HttpError(response.status, data);
    }

    return data as T;
}
