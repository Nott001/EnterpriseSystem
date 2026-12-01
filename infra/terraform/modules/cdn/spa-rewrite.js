// CloudFront Function (viewer request, default behaviour): client routes load the SPA shell.
// The API and media behaviours do not use it, so their 403 and 404 answers stay untouched (ADR 030 item 13).
function handler(event) {
  var request = event.request;
  var last = request.uri.substring(request.uri.lastIndexOf('/') + 1);
  if (last.indexOf('.') === -1) {
    request.uri = '/index.html';
  }
  return request;
}
