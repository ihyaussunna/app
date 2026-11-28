# NEW AL MAHABAH – REST API & Server Actions Documentation

---

## 1. Overview & Conventions

The NEW AL MAHABAH platform exposes a secure, high-performance API supporting both **Next.js Server Actions** (for internal client-side components) and **RESTful JSON Endpoints** (for webhooks, external integrations, and background automation).

- **Base URL**: `/api/v1`
- **Content-Type**: `application/json; charset=utf-8`
- **Authentication**: Signed HTTP-only session cookie (`__Host-mahabah-session`) or `Authorization: Bearer <API_TOKEN>` for machine-to-machine integrations.
- **Error Standard**: RFC 7807 (Problem Details for HTTP APIs).

---

## 2. Standard Response Envelope & Error Codes

### Success Envelope
```json
{
  "success": true,
  "data": { ... },
  "meta": {
    "timestamp": "2026-11-21T18:24:00Z",
    "requestId": "req_cuid_12345"
  }
}
```

### Error Envelope (RFC 7807)
```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "The provided donation parameters are invalid.",
    "details": [
      { "field": "amount", "issue": "Amount must be a positive number greater than 0" }
    ]
  }
}
```

| HTTP Status | Error Code | Description |
| :---: | :--- | :--- |
| `200 OK` | - | Request completed successfully. |
| `201 Created` | - | Resource (Payment, Donor, Handover) successfully created. |
| `400 Bad Request` | `VALIDATION_FAILED` | Input validation failed (Zod schema violation). |
| `401 Unauthorized` | `UNAUTHENTICATED` | Session missing, expired, or invalid. |
| `403 Forbidden` | `ACCESS_DENIED` | Insufficient role or tenant boundary violation. |
| `404 Not Found` | `NOT_FOUND` | Resource could not be found. |
| `409 Conflict` | `DUPLICATE_ENTRY` | Record already exists (e.g. duplicate receipt or phone). |
| `429 Too Many Req`| `RATE_LIMITED` | Rate limit exceeded. |
| `500 Server Error` | `INTERNAL_ERROR` | Unhandled server exception (logged to audit trail). |

---

## 3. Authentication Endpoints

### 3.1. User Login
- **Endpoint**: `POST /api/v1/auth/login`
- **Access**: Public
- **Request Body**:
  ```json
  {
    "username": "thq_1",
    "password": "SecurePassword123!",
    "role": "RECEIVER"
  }
  ```
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "data": {
      "user": {
        "id": "cuid_usr_01",
        "name": "JAZOOL SAYYID HASHIM BAHASSAN",
        "username": "thq_1",
        "role": "RECEIVER",
        "class": "THQ",
        "hn": "1",
        "reg": "1600"
      }
    }
  }
  ```

### 3.2. Current Session Profile
- **Endpoint**: `GET /api/v1/auth/me`
- **Access**: Authenticated

---

## 4. Donor Management Endpoints

### 4.1. List & Search Donors
- **Endpoint**: `GET /api/v1/donors`
- **Access**: `RECEIVER`, `CLASS_LEADER`, `ACCOUNTANT`, `SUPER_ADMIN`
- **Query Parameters**:
  - `query` (string, optional): Search by name, phone, or WhatsApp.
  - `classId` (string, optional): Filter by class (Admin/Accountant only).
  - `status` (string, optional): `ACTIVE`, `PENDING_RENEWAL`, `OVERDUE`.
  - `page` (number, default: 1): Pagination page index.
  - `limit` (number, default: 25): Records per page.

### 4.2. Create New Donor
- **Endpoint**: `POST /api/v1/donors`
- **Access**: `RECEIVER`, `CLASS_LEADER`, `SUPER_ADMIN`
- **Request Body**:
  ```json
  {
    "name": "Muhammed Shafi",
    "whatsapp": "+919847123456",
    "phone": "+919847123456",
    "address": "Green Villa, Calicut",
    "city": "Calicut",
    "monthlyPlanAmount": 500,
    "startMonth": "Jun"
  }
  ```

---

## 5. Payment & Donation Endpoints

### 5.1. Record New Donation
- **Endpoint**: `POST /api/v1/payments`
- **Access**: `RECEIVER`, `CLASS_LEADER`, `SUPER_ADMIN`
- **Request Body**:
  ```json
  {
    "donorId": "cuid_dnr_987",
    "amount": 1000.00,
    "donationMonths": "Jun, Jul",
    "paymentMethod": "CASH",
    "transactionDate": "2026-11-21",
    "sendWhatsAppReceipt": true
  }
  ```
- **Response `201 Created`**:
  ```json
  {
    "success": true,
    "data": {
      "paymentId": "cuid_pay_456",
      "receiptNumber": "MHB-2026-5821",
      "amount": 1000.00,
      "donorName": "Muhammed Shafi",
      "donorWhatsApp": "+919847123456",
      "status": "COMPLETED",
      "isVerified": false,
      "receiptUrl": "/verify-receipt/cuid_tok_789"
    }
  }
  ```

### 5.2. Generate Dynamic UPI QR Code
- **Endpoint**: `POST /api/v1/payments/generate-upi-qr`
- **Access**: `RECEIVER`, `CLASS_LEADER`, `SUPER_ADMIN`
- **Request Body**:
  ```json
  {
    "donorId": "cuid_dnr_987",
    "amount": 500.00,
    "donationMonths": "Aug"
  }
  ```
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "data": {
      "upiIntentUrl": "upi://pay?pa=mahabah@icici&pn=AL+MAHABAH&am=500.00&cu=INR&tn=MHB-AUG-987",
      "qrCodeDataUri": "data:image/svg+xml;base64,PHN2Zy...",
      "referenceCode": "MHB-AUG-987"
    }
  }
  ```

### 5.3. Double-Entry Verification (Class / Central Admin)
- **Endpoint**: `POST /api/v1/payments/verify`
- **Access**: `CLASS_LEADER`, `ACCOUNTANT`, `SUPER_ADMIN`
- **Request Body**:
  ```json
  {
    "paymentIds": ["cuid_pay_456", "cuid_pay_457"],
    "level": "ADMIN_CENTRAL" // or "CLASS_LEADER"
  }
  ```

---

## 6. Class Handover Endpoints

### 6.1. Submit Class Handover
- **Endpoint**: `POST /api/v1/handovers`
- **Access**: `CLASS_LEADER`
- **Request Body**:
  ```json
  {
    "handoverMonth": "June 2026",
    "amount": 45000.00,
    "leaderPhone": "+919846001122",
    "remarks": "Cash collected from 35 campaigners."
  }
  ```

### 6.2. Approve & Settle Handover
- **Endpoint**: `POST /api/v1/handovers/:id/approve`
- **Access**: `ACCOUNTANT`, `SUPER_ADMIN`

---

## 7. Webhook Listeners

### 7.1. Meta WhatsApp Cloud API Webhook
- **Endpoint**: `POST /api/v1/webhooks/whatsapp`
- **Access**: Meta Servers (Signature validated via `X-Hub-Signature-256`)
- **Handles**: `messages`, `statuses` (`sent`, `delivered`, `read`, `failed`).

### 7.2. Payment Gateway Webhook (Razorpay / Cashfree)
- **Endpoint**: `POST /api/v1/webhooks/payment`
- **Access**: Gateway Servers (HMAC signature validated)
- **Handles**: `order.paid`, `payment.failed`, `payment.captured`.
