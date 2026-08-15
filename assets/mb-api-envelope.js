/**
 * Unwrap Fredrich-style JSON from ApiResponseFactory: { status: 'success', data: { ... } }.
 */
export function unwrapMbApiData(raw) {
    if (raw != null && typeof raw === 'object' && raw.status === 'success' && raw.data != null && typeof raw.data === 'object') {
        return raw.data;
    }
    return raw;
}
