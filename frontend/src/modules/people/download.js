// @ts-check
/** File downloads for the People pages (the audit page has the same helpers). */

/**
 * The file name from `Content-Disposition`, kept to safe characters.
 * @param {string | null} header
 * @param {string} fallback
 */
export function downloadName(header, fallback) {
  const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(header ?? '');
  let name = match ? match[1] : '';
  try {
    name = decodeURIComponent(name);
  } catch {
    // Keep the raw value.
  }
  name = name.replace(/[^\w.-]/g, '_');
  return /\.csv$/i.test(name) ? name : fallback;
}

/**
 * Starts a browser download of `blob`.
 * @param {Blob} blob
 * @param {string} name
 */
export function saveBlob(blob, name) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  link.hidden = true;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 0);
}
