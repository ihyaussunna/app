# NEW AL MAHABAH – WhatsApp Cloud API Automation & Messaging Protocol

---

## 1. Architectural Strategy

NEW AL MAHABAH replaces the fragile, manual client-side links (`https://wa.me/`) of the legacy system with the **Official Meta WhatsApp Cloud API (Graph API v21.0)**. This guarantees:
1. **Zero Session Ban Risk**: Operates through an official Meta WhatsApp Business Account (WABA) rather than unauthorized scraping or browser automation.
2. **High Deliverability & Verified Sender**: Messages arrive from the official verified institutional number of **AL MAHABAH (Ihyaussunna Markaz Students' Union)**.
3. **Automated Asynchronous Dispatch**: Student volunteers do not need to manually click and send; receipts and reminders are dispatched automatically via background queues.
4. **Real-time Delivery Telemetry**: Webhooks track message states (`sent`, `delivered`, `read`, `failed`) and provide actionable audit logs.

```mermaid
sequenceDiagram
    autonumber
    actor Receiver as Student Campaigner
    participant Server as Next.js App Engine
    participant DB as MariaDB (WhatsApp Queue)
    participant Worker as Background Queue Worker
    participant Meta as Meta WhatsApp Cloud API
    actor Donor as Donor Mobile WhatsApp

    Receiver->>Server: Record Donation (₹500 for Jun, Jul)
    Server->>DB: Save Payment & Enqueue WhatsAppMessage (QUEUED)
    Server-->>Receiver: Confirm Success & Show Receipt
    
    Worker->>DB: Fetch PENDING Messages (Batch limit 50)
    Worker->>Meta: POST /v21.0/{phone_number_id}/messages (Template Payload)
    Meta-->>Worker: HTTP 200 OK (wamid.HBgLM...)
    Worker->>DB: Update Status to SENT (Store wamid)
    
    Meta->>Donor: Deliver Verified Template Message & Media
    Donor-->>Meta: Status: Delivered / Read
    Meta->>Server: POST /api/v1/webhooks/whatsapp (Status Webhook)
    Server->>DB: Update Status to DELIVERED / READ
```

---

## 2. Meta-Approved Bilingual Message Templates

All outbound proactive messages use pre-approved Meta Cloud API templates rendered in **Bilingual English & Malayalam**.

### Template 1: Instant Donation Receipt (`mahabah_donation_receipt_v1`)
- **Category**: `UTILITY`
- **Header**: Document / Image (High-res Receipt JPG/PDF)
- **Body Content**:
  > *പ്രിയപ്പെട്ട {{1}},*
  > 
  > അൽ മഹബ്ബ കാമ്പയിനിലേക്ക് താങ്കൾ നൽകിയ **₹{{2}}** (മാസങ്ങൾ: **{{3}}**) വിജയകരമായി രേഖപ്പെടുത്തിയിരിക്കുന്നു.
  > 
  > **രസീത് നമ്പർ**: `{{4}}`  
  > **സ്വീകരിച്ചത്**: {{5}} (ക്ലാസ്: {{6}})  
  > 
  > *“ഹൃദയങ്ങളെ കോർത്തുപിടിച്ച്, പുഞ്ചിരി വിടർത്തി”*  
  > താങ്കളുടെ ഉദാരമായ സഹായത്തിന് ഇഹ്‌യാഉസ്സുന്ന മർകസ് സ്റ്റുഡൻ്റ്സ് യൂണിയന്റെ (IMSU) ഹൃദയം നിറഞ്ഞ നന്ദി.
  > 
  > Dear {{1}}, Thank you for your generous contribution of ₹{{2}} to AL MAHABAH. Your receipt is attached above.
- **Buttons**:
  - `URL`: *View Official Receipt* (`https://mahabah.imsmarkaz.org/receipt/{{7}}`)

---

### Template 2: Monthly Due Reminder (`mahabah_monthly_reminder_v1`)
- **Category**: `UTILITY`
- **Body Content**:
  > *സ്നേഹാദരങ്ങളോടെ {{1}},*
  > 
  > അൽ മഹബ്ബ പ്രതിമാസ സ്കീമിലേക്ക് താങ്കൾ നൽകിവരുന്ന **{{2}}** മാസത്തെ വരിസംഖ്യയായ **₹{{3}}** അടയ്ക്കാനുള്ള സമയമായിരിക്കുന്നു.
  > 
  > താഴെ കാണുന്ന ബട്ടൺ വഴി താങ്കൾക്ക് UPI (Google Pay, PhonePe, Paytm) ഉപയോഗിച്ച് നേരിട്ട് തുക അടയ്ക്കാവുന്നതാണ്.
  > 
  > Dear {{1}}, this is a gentle reminder for your AL MAHABAH monthly contribution of ₹{{3}} for the month of {{2}}. Click below to pay instantly.
- **Buttons**:
  - `Quick Reply`: *Pay via UPI* (`upi://pay?pa=mahabah@icici&pn=AL+MAHABAH&am={{3}}`)
  - `Quick Reply`: *Contact Receiver* (`tel:{{4}}`)

---

### Template 3: Receiver Daily Digest (`mahabah_receiver_daily_digest_v1`)
- **Category**: `UTILITY`
- **Recipient**: Student Campaigners (`RECEIVER`)
- **Body Content**:
  > *പ്രിയപ്പെട്ട {{1}} ({{2}}-{{3}}),*
  > 
  > ഇന്നത്തെ അൽ മഹബ്ബ ഫോളോ-അപ്പ് വിവരങ്ങൾ:  
  > 📋 **ഇന്ന് ബന്ധപ്പെടേണ്ട ദാതാക്കൾ**: {{4}} പേർ  
  > ⏳ **കുടിശ്ശികയുള്ള തുക**: ₹{{5}}  
  > 🎯 **താങ്കളുടെ ആകെ കളക്ഷൻ**: ₹{{6}}  
  > 
  > വിശദവിവരങ്ങൾ കാണാൻ ആപ്പ് തുറക്കുക:
- **Buttons**:
  - `URL`: *Open Today's Follow-ups* (`https://mahabah.imsmarkaz.org/receiver/followups`)

---

## 3. Webhook Processing & Delivery Telemetry

The platform exposes an authenticated webhook endpoint at `/api/v1/webhooks/whatsapp`.

### Webhook Verification Handshake (`GET`)
```typescript
export async function GET(request: Request) {
  const { searchParams } = new URL(request.url);
  const mode = searchParams.get('hub.mode');
  const token = searchParams.get('hub.verify_token');
  const challenge = searchParams.get('hub.challenge');

  if (mode === 'subscribe' && token === process.env.WHATSAPP_VERIFY_TOKEN) {
    return new Response(challenge, { status: 200 });
  }
  return new Response('Forbidden', { status: 403 });
}
```

### Event Payload Processing (`POST`)
- Inspects incoming JSON for `entry[].changes[].value.statuses[]`.
- Extracts `id` (`wamid`), `recipient_id`, `status` (`delivered`, `read`, `failed`), and error payload.
- Updates the corresponding `WhatsAppMessage` record in MariaDB.
- If status is `failed`, logs error codes (e.g. `131026` for phone number not on WhatsApp) and alerts the assigned receiver.

---

## 4. Fallback Channel for Field Volunteers

If an offline situation occurs or Meta API rate-limits are reached:
- The Receiver UI provides a one-tap **"Share via WhatsApp App"** fallback button.
- Generates a pre-filled `https://api.whatsapp.com/send?phone=...&text=...` URI so the student can send the receipt text and link directly from their device.
