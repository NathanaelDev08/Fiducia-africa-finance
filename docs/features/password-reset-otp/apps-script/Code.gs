const TOKEN_PROPERTY = 'FIDUCIA_MAIL_TOKEN';

function doPost(event) {
  try {
    const body = JSON.parse(event.postData.contents);
    const expectedToken = PropertiesService.getScriptProperties().getProperty(TOKEN_PROPERTY);

    if (!expectedToken || !secureEquals(String(body.apiToken || ''), expectedToken)) {
      return jsonResponse({ ok: false, error: 'unauthorized' });
    }

    if (!body.to || !body.subject || (!body.text && !body.html)) {
      return jsonResponse({ ok: false, error: 'invalid_request' });
    }

    const options = {};
    if (body.cc) options.cc = String(body.cc);
    if (body.bcc) options.bcc = String(body.bcc);
    if (body.html) options.htmlBody = String(body.html);
    if (body.fromName) options.name = String(body.fromName);
    if (body.replyTo) options.replyTo = String(body.replyTo);

    MailApp.sendEmail({
      to: String(body.to),
      subject: String(body.subject),
      body: String(body.text || body.html.replace(/<[^>]*>/g, ' ')),
      ...options,
    });

    return jsonResponse({ ok: true });
  } catch (error) {
    return jsonResponse({ ok: false, error: 'delivery_failed' });
  }
}

function secureEquals(actual, expected) {
  if (actual.length !== expected.length) return false;

  let difference = 0;
  for (let index = 0; index < actual.length; index += 1) {
    difference |= actual.charCodeAt(index) ^ expected.charCodeAt(index);
  }

  return difference === 0;
}

function jsonResponse(payload) {
  return ContentService
    .createTextOutput(JSON.stringify(payload))
    .setMimeType(ContentService.MimeType.JSON);
}
