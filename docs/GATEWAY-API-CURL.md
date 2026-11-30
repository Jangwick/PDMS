# Central gateway API: cURL for every endpoint

Generated from the gateway's own docs (`https://api.archonnellincorporated.com/api/docs`, spec "Archon Nell Incorporated - Centralized Backend API" v1.0.0). Base URL: `https://api.archonnellincorporated.com/api/v1`.

How to use:

- Run these in **Git Bash** (the line breaks use `\`). In PowerShell, call `curl.exe` and put each command on one line.
- **Locked** endpoints need a token. Get one with *Auth → Log in*, then set it once: `TOKEN=<the token from the login answer>`.
- Replace every `<...>` with a real value. The gateway answers JSON: `{"success": true, "data": ...}` or `{"success": false, "error": {"code", "message"}}`.
- Calls that create or change data (POST/PATCH) act on the live gateway. Only send them on purpose.

| Subsystem | Endpoints |
|---|---|
| Auth | 6 |
| HRMS | 12 |
| WFM | 7 |
| Payroll | 5 |
| Shop | 7 |
| Fleet | 7 |
| SmartChain | 7 |
| PDMS | 17 |
| ESFA | 16 |
| Stubs | 2 |

## Auth

Centralized SSO, Login, Registration, and Session Profile

### POST `/auth/login`

Authenticate user and issue JWT token

Required fields: `email`, `password`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/auth/login" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email": "<email>", "password": "<password>"}'
```

### POST `/auth/register`

Register new customer account

Required fields: `email`, `password`, `fullName`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/auth/register" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email": "<email>", "password": "<password>", "fullName": "Juan Dela Cruz", "role": "customer"}'
```

### GET `/auth/me` (locked)

Retrieve authenticated user session profile and linked employee data

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/auth/me" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/auth/logout`

Clear authentication cookie and terminate session

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/auth/logout" \
  -H "Accept: application/json"
```

### POST `/auth/otp/send`

Generate and send a single-use 6-digit OTP code to an email address for any subsystem

Required fields: `email`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/auth/otp/send" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email": "<email>", "purpose": "CHECKOUT", "module": "shop"}'
```

### POST `/auth/otp/verify`

Validate a 6-digit OTP code for a given email and purpose

Required fields: `email`, `code`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/auth/otp/verify" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email": "<email>", "code": "<6-digit code>", "purpose": "CHECKOUT", "module": "shop"}'
```

## HRMS

Core Human Capital, Departments, Positions, Employees, Jobs & Applicants

### GET `/hrms/departments` (locked)

List all company departments with employee counts

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/hrms/departments" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/hrms/departments` (locked)

Create a new organizational department (Admin)

Required fields: `code`, `name`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/hrms/departments" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"code": "<6-digit code>", "name": "Technology & Systems", "description": "Software development & IT"}'
```

### GET `/hrms/positions` (locked)

List job positions

Optional filters: `department_id`.

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/hrms/positions?department_id=<department_id>" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/hrms/positions` (locked)

Create job position with salary grade

Required fields: `departmentId`, `title`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/hrms/positions" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"departmentId": "<departmentId uuid>", "title": "Full Stack Engineer", "salaryGrade": "P3", "baseSalary": 45000}'
```

### GET `/hrms/employees` (locked)

Search & list employees in directory

Optional filters: `department_id`, `status`, `search`.

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/hrms/employees?department_id=<department_id>&status=<status>&search=<search>" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/hrms/employees` (locked)

Add employee to company registry

Required fields: `firstName`, `lastName`, `email`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/hrms/employees" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"firstName": "Ana", "lastName": "Lim", "email": "<email>", "departmentId": "<departmentId uuid>", "positionId": "<positionId uuid>", "employmentStatus": "Regular"}'
```

### GET `/hrms/employees/next-no` (locked)

Get next auto-incremented employee number (e.g. EMP-0005)

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/hrms/employees/next-no" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/hrms/jobs`

Public list of open careers/job postings

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/hrms/jobs" \
  -H "Accept: application/json"
```

### POST `/hrms/jobs` (locked)

Publish a new job vacancy (Admin)

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/hrms/jobs" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/hrms/applicants` (locked)

List recruitment applicants (Admin)

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/hrms/applicants" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/hrms/applicants`

Submit candidate job application from career portal

Required fields: `jobPostingId`, `firstName`, `lastName`, `email`, `phone`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/hrms/applicants" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"jobPostingId": "<jobPostingId uuid>", "firstName": "Mark", "lastName": "Rivera", "email": "<email>", "phone": "0922-333-4444"}'
```

### POST `/hrms/applicants/{id}/hire` (locked)

One-click convert hired candidate into full employee record

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/hrms/applicants/<id>/hire" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

## WFM

Workforce Shifts, Schedules, Kiosk Attendance, Timesheets & Leaves

### GET `/wfm/shifts` (locked)

List configured work shifts

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/wfm/shifts" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/wfm/shifts` (locked)

Create a new shift schedule (Admin)

Required fields: `name`, `startTime`, `endTime`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/wfm/shifts" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "Day Logistics Shift", "startTime": "08:00", "endTime": "17:00", "breakMinutes": 60}'
```

### POST `/wfm/attendance/clock-in`

Kiosk / Web Clock-in endpoint with automated tardiness computation

Required fields: `employeeId`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/wfm/attendance/clock-in" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"employeeId": "<employeeId uuid>", "verificationMethod": "kiosk"}'
```

### POST `/wfm/attendance/clock-out`

Kiosk / Web Clock-out endpoint computing worked hours, overtime, and undertime

Required fields: `employeeId`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/wfm/attendance/clock-out" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"employeeId": "<employeeId uuid>"}'
```

### GET `/wfm/timesheets` (locked)

List cutoff timesheets for payroll reconciliation

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/wfm/timesheets" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/wfm/timesheets/generate` (locked)

Auto-aggregate attendance logs into submitted timesheet for a cutoff

Required fields: `employeeId`, `periodFrom`, `periodTo`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/wfm/timesheets/generate" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"employeeId": "<employeeId uuid>", "periodFrom": "2026-10-01", "periodTo": "2026-10-15"}'
```

### GET `/wfm/intelligence/alerts` (locked)

AI Decision Support: Anomaly alerts for frequent tardiness and pending items

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/wfm/intelligence/alerts" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

## Payroll

Payroll Runs, Automatic Calculation Engine, Payslips & HMO

### GET `/payroll/runs` (locked)

List payroll runs with totals and statuses

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/payroll/runs" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/payroll/runs/compute` (locked)

Execute Automated Payroll Computation Engine reading WFM timesheets & HR salaries

Required fields: `periodFrom`, `periodTo`, `payDate`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/payroll/runs/compute" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"periodFrom": "2026-10-01", "periodTo": "2026-10-15", "payDate": "2026-10-15", "runType": "regular"}'
```

### GET `/payroll/runs/{id}` (locked)

Get payroll run details with itemized payslips list

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/payroll/runs/<id>" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/payroll/payslips/{id}` (locked)

Get single payslip with itemized breakdown lines (SSS, PhilHealth, Tax, OT)

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/payroll/payslips/<id>" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/payroll/integrations/finance/payroll-runs`

Finance Subsystem Integration: Read funded payroll amounts and funding receipts

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/payroll/integrations/finance/payroll-runs" \
  -H "Accept: application/json"
```

## Shop

E-Commerce Catalog, Vouchers, Checkout, Order Tracking, Cancellations, Returns & Reviews

### GET `/shop/categories`

Public list of chemical product categories

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/shop/categories" \
  -H "Accept: application/json"
```

### GET `/shop/products`

Public product catalog with search, filter, and ratings

Optional filters: `category`, `search`.

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/shop/products?category=<category>&search=<search>" \
  -H "Accept: application/json"
```

### POST `/shop/vouchers/validate`

Validate coupon/voucher discount against cart total

Required fields: `code`, `subtotal`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/shop/vouchers/validate" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"code": "<6-digit code>", "subtotal": 5000}'
```

### POST `/shop/orders`

Cart checkout: Creates order and triggers automated Fleetops delivery dispatch

Required fields: `customerName`, `customerEmail`, `customerPhone`, `deliveryAddress`, `paymentMethod`, `subtotal`, `total`, `items`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/shop/orders" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"customerName": "Megaworld Construction", "customerEmail": "purchasing@megaworld.com", "customerPhone": "0917-888-9999", "deliveryAddress": "BGC Tower 4 Site, Taguig City", "paymentMethod": "<paymentMethod>", "subtotal": 12500, "total": 12500, "items": "<items>"}'
```

### GET `/shop/orders/track/{identifier}`

Public order tracking returning live 5-stage shipment progression

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/shop/orders/track/<identifier>" \
  -H "Accept: application/json"
```

### POST `/shop/orders/{identifier}/cancellation-requests`

Request early order cancellation (SmartChain-compatible)

Required fields: `external_request_id`, `reason`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/shop/orders/<identifier>/cancellation-requests" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"external_request_id": "CANCEL-DEMO", "reason": "Customer requested early cancellation"}'
```

### POST `/shop/return-requests`

Submit one return line for review (SmartChain-compatible)

Required fields: `external_request_id`, `external_order_id`, `external_line_id`, `quantity`, `reason`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/shop/return-requests" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"external_request_id": "RET-DEMO", "external_order_id": "ORDER-DEMO", "external_line_id": "LINE-1", "quantity": 1, "reason": "DAMAGED"}'
```

## Fleet

Vehicles, Drivers, Delivery Dispatches, Fuel Logs & GPS Tracking

### GET `/fleet/vehicles` (locked)

List fleet logistics vehicles and statuses (Available, On Trip)

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/fleet/vehicles" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/fleet/drivers` (locked)

List drivers joined with HR employee data

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/fleet/drivers" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/fleet/dispatches` (locked)

Delivery dispatch board linking orders, vehicles, and assigned drivers

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/fleet/dispatches" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### PATCH `/fleet/dispatches/{id}/assign` (locked)

Assign vehicle & driver. Cascades status to E-Commerce store tracking (Factory Packed)

Required fields: `vehicleId`, `driverId`.

```bash
curl -X PATCH "https://api.archonnellincorporated.com/api/v1/fleet/dispatches/<id>/assign" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"vehicleId": "<vehicleId uuid>", "driverId": "<driverId uuid>"}'
```

### POST `/fleet/dispatches/{id}/start` (locked)

Driver departs. Cascades status to E-Commerce store tracking (Out for Delivery)

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/fleet/dispatches/<id>/start" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/fleet/dispatches/{id}/complete` (locked)

Driver completes delivery with proof image. Cascades status to E-Commerce (Delivered)

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/fleet/dispatches/<id>/complete" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"proofOfDeliveryUrl": "<proofOfDeliveryUrl>", "endOdometer": "<endOdometer>"}'
```

### POST `/fleet/location` (locked)

Driver mobile app transmits live GPS coordinates and speed

Required fields: `vehicleId`, `latitude`, `longitude`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/fleet/location" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"vehicleId": "<vehicleId uuid>", "dispatchId": "<dispatchId uuid>", "latitude": 14.5995, "longitude": 120.9842, "speed": 45.2}'
```

## SmartChain

SmartChain External Integration (Logistics Status Events, Delivery Requests, Finance Events, POs & Disbursements)

### POST `/smartchain/logistics/status-events`

Report a shipment status event (IN_TRANSIT or DELIVERED)

Required fields: `schema_version`, `event_id`, `delivery_request_id`, `partner_delivery_request_id`, `status`, `occurred_at`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/smartchain/logistics/status-events" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"schema_version": "1.0", "event_id": "evt-demo-001", "delivery_request_id": "d290f1ee-6c54-4b01-90e6-d701748f0851", "partner_delivery_request_id": "LSP-DEMO-001", "status": "IN_TRANSIT", "occurred_at": "2026-01-15T09:30:00+08:00", "note": "Shipment departed the warehouse.", "proof_reference": "<proof_reference>"}'
```

### GET `/smartchain/logistics/delivery-requests`

List SmartChain delivery requests

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/smartchain/logistics/delivery-requests" \
  -H "Accept: application/json"
```

### POST `/smartchain/logistics/delivery-requests`

Submit delivery request (SmartChain to Logistics)

Required fields: `delivery_request_id`, `order_reference`, `shipment_reference`, `partner_code`, `items`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/smartchain/logistics/delivery-requests" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"schema_version": "1.0", "source_system": "SMARTCHAIN", "delivery_request_id": "d290f1ee-6c54-4b01-90e6-d701748f0851", "order_reference": "ORD-DEMO", "shipment_reference": "PKG-DEMO", "partner_code": "DEMO_LOGISTICS", "pickup": "<pickup>", "recipient": "<recipient>", "required_delivery_at": "<required_delivery_at>", "items": "<items>", "callback": "<callback>"}'
```

### POST `/smartchain/financial/events`

Record a pending financial event (Finance to SmartChain)

Required fields: `schema_version`, `event_id`, `event_type`, `occurred_at`, `reference`, `status`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/smartchain/financial/events" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"schema_version": "1.0", "event_id": "FIN-EVT-DEMO", "event_type": "AP_PAYMENT_UPDATE", "occurred_at": "2026-12-02T14:00:00+08:00", "reference": "AP-DEMO", "status": "PAID", "amount": "20.00", "currency": "PHP"}'
```

### POST `/smartchain/finance/purchase-orders`

Submit purchase order (SmartChain to Finance)

Required fields: `message_id`, `external_reference_id`, `category_type`, `total_amount`, `supplier`, `items`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/smartchain/finance/purchase-orders" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"schema_version": "1.0", "source_system": "SMARTCHAIN", "message_id": "899e4394-655b-49ea-8074-d4687382e565", "external_reference_id": "PO-DEMO", "category_type": "INVENTORY_PURCHASE", "currency": "PHP", "total_amount": "20.00", "supplier": "<supplier>", "items": "<items>"}'
```

### POST `/smartchain/finance/request-disbursement`

Submit AP obligation / disbursement request (SmartChain to Finance)

Required fields: `external_module`, `external_reference_id`, `category_type`, `amount`, `payee_info`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/smartchain/finance/request-disbursement" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"external_module": "SUPPLY_CHAIN", "external_reference_id": "AP-DEMO", "category_type": "INVENTORY_PURCHASE", "amount": 20, "payee_info": "<payee_info>", "description": "QA-accepted inventory for PO-DEMO"}'
```

### GET `/smartchain/finance/events`

List recorded SmartChain financial events, purchase orders, and disbursements

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/smartchain/finance/events" \
  -H "Accept: application/json"
```

## PDMS

Performance & Development Management System (Competencies, Goals, KPIs, Reviews, Learning, Succession, Recognition & HR2 Workforce Records)

### GET `/pdms/workforce-records` (locked)

List HR2/WFM workforce records synced to PDMS

Optional filters: `employee_code`.

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/workforce-records?employee_code=<employee_code>" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/pdms/workforce-records`

Ingest HR2/WFM workforce records batch (up to 500 rows)

Required fields: `records`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/pdms/workforce-records" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"records": "<records>"}'
```

### POST `/pdms/workforce-records/sync-from-wfm` (locked)

Aggregate live WFM attendance, schedules, leaves & overtime into PDMS workforce records

Required fields: `period_start`, `period_end`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/pdms/workforce-records/sync-from-wfm" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"period_start": "2026-11-01", "period_end": "2026-11-30"}'
```

### GET `/pdms/dashboard` (locked)

Get PDMS dashboard counts and average performance health score

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/dashboard" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/pdms/competencies` (locked)

List active competencies

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/competencies" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/pdms/competencies` (locked)

Create a competency

Required fields: `name`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/pdms/competencies" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"code": "<6-digit code>", "name": "Chemical Quality Assurance", "category": "Technical", "description": "Ability to inspect raw materials and batch outputs."}'
```

### GET `/pdms/goals` (locked)

List employee & organizational goals

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/goals" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/pdms/goals` (locked)

Create a goal

Required fields: `title`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/pdms/goals" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"employee_id": "fc84931c-ffd2-451f-a7d1-005f3dafe08b", "title": "Reduce Batch Defect Rate Below 1.5%", "description": "Implement automated lab sampling checks.", "progress": 25, "weight": 75, "status": "In Progress", "due_date": "2026-12-31"}'
```

### GET `/pdms/kpis` (locked)

List KPIs

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/kpis" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/pdms/kpis` (locked)

Create a KPI

Required fields: `name`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/pdms/kpis" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "On-Time Delivery & Attendance Rate", "source": "manual", "unit": "%", "target_value": 95, "direction": "higher", "frequency": "monthly"}'
```

### GET `/pdms/performance-reviews` (locked)

List performance reviews

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/performance-reviews" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/pdms/performance-reviews` (locked)

Create a performance review

Required fields: `cycle_name`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/pdms/performance-reviews" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"employee_id": "fc84931c-ffd2-451f-a7d1-005f3dafe08b", "cycle_name": "Q4 2026 Annual Review", "score": 88.5, "status": "Completed", "comments": "Consistent quality assurance output."}'
```

### GET `/pdms/courses` (locked)

List learning courses

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/courses" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/pdms/trainings` (locked)

List training programs

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/trainings" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/pdms/succession-positions` (locked)

List succession planning positions

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/succession-positions" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### GET `/pdms/recognitions` (locked)

List social recognitions

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/pdms/recognitions" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### POST `/pdms/recognitions` (locked)

Create a social recognition

Required fields: `message`.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/pdms/recognitions" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"recipient_employee_id": "fc84931c-ffd2-451f-a7d1-005f3dafe08b", "sender_employee_id": "<sender_employee_id uuid>", "category": "Safety Excellence", "message": "Zero-defect batch testing across 30 consecutive shifts."}'
```

## ESFA

E-Commerce Support, Finance & Administration (Tickets, Knowledge Base, Payments, Refunds, Shipping Quotes, Shipments & Webhooks)

### GET `/esfa/tickets`

List support tickets

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/esfa/tickets" \
  -H "Accept: application/json"
```

### POST `/esfa/tickets`

Create a customer support ticket

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/esfa/tickets" \
  -H "Accept: application/json"
```

### GET `/esfa/tickets/{reference}`

Get ticket conversation by reference

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/esfa/tickets/<reference>" \
  -H "Accept: application/json"
```

### POST `/esfa/tickets/{reference}/messages`

Reply to a support ticket

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/esfa/tickets/<reference>/messages" \
  -H "Accept: application/json"
```

### POST `/esfa/tickets/{reference}/csat`

Submit CSAT rating (1-5) for a ticket

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/esfa/tickets/<reference>/csat" \
  -H "Accept: application/json"
```

### GET `/esfa/kb/articles`

List published Knowledge Base articles

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/esfa/kb/articles" \
  -H "Accept: application/json"
```

### POST `/esfa/payments`

Create a payment (amounts in centavos, PHP)

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/esfa/payments" \
  -H "Accept: application/json"
```

### GET `/esfa/payments/{reference}`

Get payment by reference

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/esfa/payments/<reference>" \
  -H "Accept: application/json"
```

### POST `/esfa/refunds`

Request a refund (centavos)

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/esfa/refunds" \
  -H "Accept: application/json"
```

### GET `/esfa/refunds/{reference}`

Get refund by reference

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/esfa/refunds/<reference>" \
  -H "Accept: application/json"
```

### POST `/esfa/quotes`

Calculate shipping quotes

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/esfa/quotes" \
  -H "Accept: application/json"
```

### POST `/esfa/shipments`

Book a shipment

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/esfa/shipments" \
  -H "Accept: application/json"
```

### GET `/esfa/shipments/{reference}`

Get shipment by reference or tracking number

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/esfa/shipments/<reference>" \
  -H "Accept: application/json"
```

### GET `/esfa/analytics/summary`

Get ESFA support, payments, refunds, and shipments summary

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/esfa/analytics/summary" \
  -H "Accept: application/json"
```

### GET `/esfa/webhook-endpoints`

List registered ESFA outbound webhook endpoints

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/esfa/webhook-endpoints" \
  -H "Accept: application/json"
```

### POST `/esfa/webhook-endpoints`

Register an ESFA outbound webhook endpoint

The docs give no body for this call.

```bash
curl -X POST "https://api.archonnellincorporated.com/api/v1/esfa/webhook-endpoints" \
  -H "Accept: application/json"
```

## Stubs

Mock Endpoints for External Capstone Subsystems (Finance & SCM)

### GET `/stubs/finance/accounts`

Finance general ledger account balances stub

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/stubs/finance/accounts" \
  -H "Accept: application/json"
```

### GET `/stubs/scm/warehouses`

Supply chain warehouse capacity and utilization stub

```bash
curl -X GET "https://api.archonnellincorporated.com/api/v1/stubs/scm/warehouses" \
  -H "Accept: application/json"
```
