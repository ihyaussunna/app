# NEW AL MAHABAH – System Architecture & Technical Specification

---

## 1. High-Level Architecture Overview

NEW AL MAHABAH is engineered as a unified, fullstack, type-safe web application built on the **Next.js App Router** framework with **TypeScript**, **Tailwind CSS**, and **Prisma ORM**. It operates as a decoupled, standalone platform running independently of the legacy PHP application.

```mermaid
graph TD
    subgraph ClientDevices["Client Devices & Browsers"]
        Mobile["Mobile Web App<br/>(1,250 Student Receivers)"]
        Tablet["Tablet Web App<br/>(17 Class Leaders)"]
        Desktop["Admin Desktop Portal<br/>(Accountants & Super Admins)"]
    end

    subgraph CDN_Edge["Edge & Security Layer (Cloudflare / Hostinger Edge)"]
        WAF["WAF & DDoS Mitigation"]
        SSL["TLS 1.3 Termination"]
        StaticCache["Static Asset Cache (Next.js Static / Images)"]
    end

    subgraph ApplicationServer["Application Tier (Node.js 22 LTS / Hostinger VPS)"]
        NextServer["Next.js 15 Fullstack Engine (App Router)"]
        
        subgraph InternalModules["Core Application Services"]
            AuthService["Auth.js / NextAuth (Argon2id + RBAC)"]
            DonorService["Donor CRM & Plan Engine"]
            PaymentService["Payment & Handover Reconciliation"]
            ReceiptGen["Dynamic Bilingual Receipt Generator (Canvas/SVG)"]
            WhatsAppWorker["WhatsApp Queue & Webhook Dispatcher"]
            AuditService["Immutable Audit Logging"]
        end
        
        NextServer --> AuthService
        NextServer --> DonorService
        NextServer --> PaymentService
        NextServer --> ReceiptGen
        NextServer --> WhatsAppWorker
        NextServer --> AuditService
    end

    subgraph DataStorage["Data & Storage Tier"]
        PrismaORM["Prisma ORM (Connection Pool)"]
        PrimaryDB[("Production MariaDB / MySQL 8.0<br/>(NEW AL MAHABAH Normalized Schema)")]
        LocalFiles["Local Secured Storage / Object Storage<br/>(Generated Receipts & Assets)"]
        
        PrismaORM --- PrimaryDB
        ReceiptGen --> LocalFiles
        InternalModules --> PrismaORM
    end

    subgraph ExternalGateways["External Enterprise Gateways"]
        MetaWhatsApp["Meta WhatsApp Cloud API (v21.0)<br/>Templates, Webhooks, Delivery Status"]
        PaymentGateways["Payment Gateways<br/>(Razorpay / Cashfree / Dynamic UPI Intent)"]
    end

    subgraph LegacyBridge["Legacy Migration Bridge (Isolated)"]
        LegacyDB[("Existing Production MySQL<br/>(Read-Only Snapshot)")]
        MigrationETL["Migration & Reconciliation Engine"]
        LegacyDB -.->|Read-Only Extraction| MigrationETL
        MigrationETL -->|Checksum Verified Seed| PrimaryDB
    end

    Mobile --> WAF
    Tablet --> WAF
    Desktop --> WAF
    WAF --> SSL
    SSL --> NextServer
    WhatsAppWorker <--> MetaWhatsApp
    PaymentService <--> PaymentGateways
```

---

## 2. Technology Stack Selection & Rationale

| Layer | Selected Technology | Version / Specification | Rationale & Enterprise Benefits |
| :--- | :--- | :--- | :--- |
| **Framework** | **Next.js** | 15.x (App Router) | Unified SSR, Server Actions, streaming, and edge-ready API routes. Zero API boilerplate. |
| **Language** | **TypeScript** | 5.x (Strict Mode) | Full-stack end-to-end type safety from database models to frontend UI components. |
| **Styling** | **Tailwind CSS** | 4.x / 3.4.x | Utility-first, zero runtime CSS overhead, rapid fintech UI development, theme tokens. |
| **UI Components** | **shadcn/ui + Radix** | Latest | Unstyled, accessible, fully customizable React primitives with dark/light mode support. |
| **Icons** | **Lucide Icons** | Latest | Crisp, lightweight, modern stroke icons ideal for financial dashboards and actions. |
| **Data Viz** | **Recharts** | 2.x | Declarative, responsive React SVG charting for collection speedometers and trends. |
| **ORM** | **Prisma ORM** | 5.x / 6.x | Robust schema migrations, declarative modeling, strong typing, connection pooling. |
| **Database** | **MySQL / MariaDB** | 8.0+ / 10.11+ | Fully compatible with Hostinger managed databases and high-volume relational data. |
| **Authentication**| **Auth.js (NextAuth)**| 5.x | Secure session cookies, Argon2id password hashing, native RBAC middleware. |
| **WhatsApp API** | **Meta Cloud API** | Graph API v21.0 | Official WhatsApp Business API; high deliverability, no third-party session ban risk. |
| **Payment Gateway**| **Razorpay & Cashfree**| Latest SDKs | Standard Indian payment rails: UPI deep-links, dynamic QR, net banking, cards. |
| **Hosting** | **Hostinger VPS / Cloud**| Ubuntu 22.04 / 24.04 LTS | Cost-effective, full root control, Node.js 22 LTS, PM2 cluster, Nginx reverse proxy. |

---

## 3. Core Architectural Modules

### 3.1. Client & Presentation Layer
The presentation tier is designed around a **mobile-first, responsive fintech layout**:
- **Student Campaigners (Mobile-first View)**: Optimized for single-handed mobile use in field campaigns. Quick-entry forms with auto-formatting, phone number validation, instant UPI QR code display, and one-tap receipt sharing.
- **Class Leaders (Tablet/Desktop View)**: Real-time class dashboard showing student rankings, cash held in hand, and verification checklists. Class handover generator with printable slip.
- **Accountants & Super Admins (Desktop Command Center)**: Comprehensive financial ledger, multi-class comparison charts, overdue alerts, WhatsApp broadcast console, and system audit logs.

### 3.2. Application & API Layer (Next.js App Router)
The backend architecture leverages modern Next.js primitives:
- **Server Actions**: Direct mutate actions for form submissions (`createDonation`, `renewDonation`, `submitHandover`, `verifyCollection`) with built-in CSRF protection and schema validation via **Zod**.
- **Route Handlers (`/api/v1/*`)**: RESTful JSON endpoints for asynchronous background operations:
  - `/api/v1/webhooks/whatsapp`: Webhook endpoint for Meta Cloud API status updates (`sent`, `delivered`, `read`, `failed`).
  - `/api/v1/webhooks/payment`: Webhook endpoint for Razorpay/Cashfree transaction status updates with HMAC-SHA256 signature verification.
  - `/api/v1/reports/export`: Streaming generation of Excel (`exceljs`) and PDF reports.
- **Middleware Guard (`middleware.ts`)**: Global edge middleware enforcing session integrity and role-based route permissions (`/admin/*`, `/leader/*`, `/receiver/*`).

### 3.3. Dynamic Receipt Generation Engine
One of the most critical requirements is generating beautiful, verifiable bilingual (English/Malayalam) receipts that match or exceed the legacy visual template while introducing cryptographic verification.
- **Dual Output Support**:
  1. High-resolution JPG/PNG images generated on-the-fly for direct WhatsApp image messages.
  2. Printable PDF vouchers with embedded QR codes linking to the public verification portal (`/verify-receipt/[token]`).
- **Cryptographic Watermark**: Each receipt contains a unique hash derived from the payment ID, timestamp, and amount to prevent fraudulent tampering.

### 3.4. WhatsApp Automation Engine
Unlike the legacy system which forced students to click individual `wa.me` links:
- **Asynchronous Queue**: Message dispatch is queued in the database (`WhatsAppMessage` table) with retry mechanisms and exponential backoff.
- **Rate-Limiting & Compliance**: Messages are throttled to comply with Meta's messaging tier limits (starting at 1,000 conversations/24h and scaling to 10k/100k).
- **Template Management**: Standardized pre-approved Meta message templates for:
  - *Instant Donation Receipt* (Includes donor name, amount, months, receiver details, and receipt download link).
  - *Monthly Due Reminder* (Personalized pledge reminder with direct UPI payment button).
  - *Daily Receiver Digest* (Morning summary delivered to students with target follow-ups).

---

## 4. Legacy Integration & Migration Bridge

To satisfy the zero-impact constraint on the existing production website:
1. **Isolated Read-Only Access**: The migration bridge connects exclusively via a read-only database user or imports a static snapshot SQL dump.
2. **Deterministic Data Transformation (ETL)**:
   - Denormalized `donations` records are split into relational entities (`Donor`, `DonationPlan`, `Installment`, `Payment`, `Receipt`).
   - Legacy IDs are preserved as immutable reference keys (`legacyId`, `legacyReceiptNo`).
3. **Double-Entry Financial Validation**:
   - The total sum of verified legacy donations (`SELECT SUM(amount) FROM donations WHERE is_verified = 1`) must match the sum of imported verified payments to the exact paise.
   - Any discrepancy halts the migration process and generates an audit discrepancy report.

---

## 5. Deployment Topology & Infrastructure on Hostinger

```mermaid
graph LR
    subgraph Internet
        UserBrowser["User / Field Volunteer"]
        MetaCloud["Meta Graph API"]
        GatewayServer["Razorpay / Cashfree"]
    end

    subgraph HostingerEnvironment["Hostinger VPS Infrastructure (Ubuntu 22.04 LTS)"]
        subgraph NetworkEdge["Nginx Reverse Proxy & Firewall"]
            UFW["UFW Firewall (Ports 80, 443, SSH)"]
            Nginx["Nginx Web Server (Reverse Proxy & Rate Limit)"]
            Certbot["Let's Encrypt SSL (Auto-renewal)"]
        end

        subgraph ProcessManager["PM2 Process Cluster"]
            PM2_Instance1["Next.js Node Instance (Cluster Mode - Worker 1)"]
            PM2_Instance2["Next.js Node Instance (Cluster Mode - Worker 2)"]
            PM2_Queue["Background Cron & WhatsApp Worker"]
        end

        subgraph StorageLayer["Local Storage & Database"]
            MySQLServer[("MariaDB 10.11 Server<br/>(Normalized Schema + Fast Indexes)")]
            AssetStorage["Encrypted Local Disk Storage<br/>(Receipt Assets & Logs)"]
        end
    end

    UserBrowser -->|HTTPS :443| Nginx
    MetaCloud -->|Webhook POST| Nginx
    GatewayServer -->|Webhook POST| Nginx
    Nginx --> PM2_Instance1
    Nginx --> PM2_Instance2
    PM2_Instance1 --- MySQLServer
    PM2_Instance2 --- MySQLServer
    PM2_Queue --- MySQLServer
    PM2_Instance1 --> AssetStorage
```

### Key Infrastructure Specifications:
- **Nginx Configuration**: Configured with gzip compression, HTTP/2 protocol, strict SSL ciphers, and security headers (`X-Frame-Options`, `X-Content-Type-Options`, `Content-Security-Policy`).
- **Node.js Process Cluster**: PM2 running in cluster mode utilizing all CPU cores with automatic restart on crash and memory threshold management.
- **Database Tuning**: MariaDB configured with `innodb_buffer_pool_size` tuned to 70% of available RAM, query caching disabled in favor of indexed lookups, and `utf8mb4_unicode_ci` collation.
