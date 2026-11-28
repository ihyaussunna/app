const http = require('http');
const fs = require('fs');
const path = require('path');

const PORT = process.env.PORT || 3005;
const PUBLIC_DIR = path.join(__dirname, 'public');

const MIME_TYPES = {
  '.html': 'text/html; charset=UTF-8',
  '.css': 'text/css; charset=UTF-8',
  '.js': 'application/javascript; charset=UTF-8',
  '.json': 'application/json; charset=UTF-8',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.svg': 'image/svg+xml',
  '.ico': 'image/x-icon',
  '.apk': 'application/vnd.android.package-archive',
  '.bat': 'application/x-msdos-program',
};

const server = http.createServer((req, res) => {
  // CORS Headers
  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
  res.setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');

  if (req.method === 'OPTIONS') {
    res.writeHead(204);
    res.end();
    return;
  }

  // Handle mock API endpoints
  if (req.url === '/api/save_analysis' && req.method === 'POST') {
    let body = '';
    req.on('data', chunk => { body += chunk; });
    req.on('end', () => {
      try {
        fs.writeFileSync(path.join(__dirname, 'template_analysis.json'), body);
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ ok: true }));
      } catch (e) {
        res.writeHead(500);
        res.end(e.message);
      }
    });
    return;
  }

  if (req.url.startsWith('/api/v1/')) {
    res.setHeader('Content-Type', 'application/json');
    if (req.url === '/api/v1/stats') {
      res.writeHead(200);
      res.end(JSON.stringify({
        totalDonors: 3464,
        totalCollection: 659133,
        activeReceivers: 1202,
        topClass: 'NF3',
        todayEntry: 300,
        classesCount: 17,
        whatsappSent: 3464,
        whatsappDelivered: 3390,
        whatsappRead: 3120,
        whatsappFailed: 8
      }));
      return;
    }

    const configPath = path.join(__dirname, 'integrations.json');
    const getConfig = () => {
      let config = {
        whatsapp: {
          wabaId: process.env.WHATSAPP_WABA_ID || '',
          phoneId: process.env.WHATSAPP_PHONE_ID || '',
          displayPhoneNumber: process.env.WHATSAPP_DISPLAY_PHONE || '',
          verifiedName: process.env.WHATSAPP_VERIFIED_NAME || '',
          accessToken: process.env.WHATSAPP_ACCESS_TOKEN || '',
          enabled: false
        },
        payment: {
          provider: 'razorpay',
          mode: 'test',
          keyId: process.env.RAZORPAY_KEY_ID || '',
          keySecret: process.env.RAZORPAY_KEY_SECRET || '',
          webhookSecret: process.env.RAZORPAY_WEBHOOK_SECRET || '',
          enabled: false
        }
      };
      if (fs.existsSync(configPath)) {
        try {
          const disk = JSON.parse(fs.readFileSync(configPath, 'utf8'));
          config = {
            whatsapp: { ...config.whatsapp, ...(disk.whatsapp || {}) },
            payment: { ...config.payment, ...(disk.payment || {}) }
          };
        } catch (e) {}
      }
      return config;
    };

    if (req.url === '/api/v1/integrations' && req.method === 'GET') {
      res.writeHead(200);
      res.end(JSON.stringify(getConfig()));
      return;
    }

    if (req.url === '/api/v1/integrations' && req.method === 'POST') {
      let body = '';
      req.on('data', chunk => { body += chunk; });
      req.on('end', () => {
        try {
          const parsed = JSON.parse(body);
          const current = getConfig();
          const merged = {
            whatsapp: { ...current.whatsapp, ...(parsed.whatsapp || {}) },
            payment: { ...current.payment, ...(parsed.payment || {}) }
          };
          fs.writeFileSync(configPath, JSON.stringify(merged, null, 2), 'utf8');
          res.writeHead(200);
          res.end(JSON.stringify({ success: true, message: 'Settings saved successfully' }));
        } catch (e) {
          res.writeHead(400);
          res.end(JSON.stringify({ success: false, error: e.message }));
        }
      });
      return;
    }

    if (req.url === '/api/v1/send_whatsapp' && req.method === 'POST') {
      let body = '';
      req.on('data', chunk => { body += chunk; });
      req.on('end', async () => {
        try {
          const { to, mode = 'template', message, templateName = 'hello_world', languageCode = 'en_US' } = JSON.parse(body);
          const cfg = getConfig();
          const { phoneId, accessToken, displayPhoneNumber } = cfg.whatsapp;

          if (!phoneId || !accessToken) {
            res.writeHead(400);
            res.end(JSON.stringify({ success: false, error: 'WhatsApp API is not configured yet.' }));
            return;
          }
          if (!to || !to.trim()) {
            res.writeHead(400);
            res.end(JSON.stringify({ success: false, error: 'Recipient phone number is required.' }));
            return;
          }

          let cleanPhone = to.replace(/[^0-9]/g, '');
          if (cleanPhone.length === 10) cleanPhone = '91' + cleanPhone;

          const payload = mode === 'text' && message
            ? {
                messaging_product: 'whatsapp',
                to: cleanPhone,
                type: 'text',
                text: { body: message }
              }
            : {
                messaging_product: 'whatsapp',
                to: cleanPhone,
                type: 'template',
                template: {
                  name: templateName,
                  language: { code: languageCode }
                }
              };

          const metaRes = await fetch(`https://graph.facebook.com/v21.0/${phoneId}/messages`, {
            method: 'POST',
            headers: {
              'Authorization': `Bearer ${accessToken}`,
              'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
          });
          const metaData = await metaRes.json();

          if (metaRes.ok && metaData.messages) {
            res.writeHead(200);
            res.end(JSON.stringify({
              success: true,
              to: cleanPhone,
              from: displayPhoneNumber || phoneId,
              messageId: metaData.messages[0].id,
              status: metaData.messages[0].message_status || 'accepted'
            }));
          } else {
            res.writeHead(400);
            res.end(JSON.stringify({
              success: false,
              error: metaData.error?.message || 'Meta API returned an error',
              code: metaData.error?.code
            }));
          }
        } catch (e) {
          res.writeHead(500);
          res.end(JSON.stringify({ success: false, error: e.message }));
        }
      });
      return;
    }

    if (req.url === '/api/v1/test_whatsapp' && req.method === 'POST') {
      let body = '';
      req.on('data', chunk => { body += chunk; });
      req.on('end', async () => {
        try {
          const { phoneId, accessToken, testPhone } = JSON.parse(body);
          if (!phoneId || !accessToken) {
            res.writeHead(400);
            res.end(JSON.stringify({ success: false, error: 'Phone ID and Access Token are required' }));
            return;
          }

          // If testPhone provided, send test template message
          if (testPhone && testPhone.trim()) {
            const cleanPhone = testPhone.replace(/[^0-9]/g, '');
            const metaRes = await fetch(`https://graph.facebook.com/v21.0/${phoneId}/messages`, {
              method: 'POST',
              headers: {
                'Authorization': `Bearer ${accessToken}`,
                'Content-Type': 'application/json'
              },
              body: JSON.stringify({
                messaging_product: 'whatsapp',
                to: cleanPhone,
                type: 'template',
                template: {
                  name: 'hello_world',
                  language: { code: 'en_US' }
                }
              })
            });

            const metaData = await metaRes.json();
            if (metaRes.ok && metaData.messages) {
              res.writeHead(200);
              res.end(JSON.stringify({
                success: true,
                message: `WhatsApp message sent successfully to ${cleanPhone}! Message ID: ${metaData.messages[0].id}`
              }));
              return;
            } else {
              res.writeHead(400);
              res.end(JSON.stringify({
                success: false,
                error: metaData.error?.message || 'Meta API returned error'
              }));
              return;
            }
          }

          // Verify connection to Meta Graph API
          const verifyRes = await fetch(`https://graph.facebook.com/v21.0/${phoneId}`, {
            headers: { 'Authorization': `Bearer ${accessToken}` }
          });
          const verifyData = await verifyRes.json();

          if (verifyRes.ok && verifyData.id) {
            res.writeHead(200);
            res.end(JSON.stringify({
              success: true,
              message: `Verified! Connected to Meta WhatsApp (${verifyData.display_phone_number || verifyData.verified_name || 'Active'}).`
            }));
          } else {
            res.writeHead(400);
            res.end(JSON.stringify({
              success: false,
              error: verifyData.error?.message || 'Verification failed'
            }));
          }
        } catch (e) {
          res.writeHead(500);
          res.end(JSON.stringify({ success: false, error: e.message }));
        }
      });
      return;
    }

    res.writeHead(200);
    res.end(JSON.stringify({ success: true, message: 'NEW AL MAHABAH API' }));
    return;
  }

  // Clean URL path
  let safePath = path.normalize(req.url.split('?')[0]);
  if (safePath === '/' || safePath === '\\') {
    safePath = '/index.html';
  }

  const filePath = path.join(PUBLIC_DIR, safePath);

  // Check file exists
  fs.stat(filePath, (err, stats) => {
    if (err || !stats.isFile()) {
      // Fallback to index.html for SPA routing
      const indexPath = path.join(PUBLIC_DIR, 'index.html');
      fs.readFile(indexPath, (readErr, content) => {
        if (readErr) {
          res.writeHead(404, { 'Content-Type': 'text/plain' });
          res.end('404 Not Found');
        } else {
          res.writeHead(200, { 'Content-Type': 'text/html; charset=UTF-8' });
          res.end(content);
        }
      });
      return;
    }

    const ext = path.extname(filePath).toLowerCase();
    const contentType = MIME_TYPES[ext] || 'application/octet-stream';

    fs.readFile(filePath, (readErr, content) => {
      if (readErr) {
        res.writeHead(500, { 'Content-Type': 'text/plain' });
        res.end('Internal Server Error');
      } else {
        const headers = { 'Content-Type': contentType };
        if (ext === '.apk') {
          headers['Content-Disposition'] = 'attachment; filename="AL_MAHABAH.apk"';
          headers['Content-Length'] = content.length;
        } else if (ext === '.bat') {
          headers['Content-Disposition'] = 'attachment; filename="AL_MAHABAH_Desktop_Setup.bat"';
          headers['Content-Length'] = content.length;
        }
        res.writeHead(200, headers);
        res.end(content);
      }
    });
  });
});

server.listen(PORT, () => {
  console.log(`✅ NEW AL MAHABAH Localhost Server is running on http://localhost:${PORT}`);
});
