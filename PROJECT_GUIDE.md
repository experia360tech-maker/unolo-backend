# What does this project do?

This software helps a company manage employees who work away from the office. A sales representative can see which shops to visit, record orders and submit expenses. Their manager can check progress and decide who needs help.

This guide covers the 21 features built into the backend. The backend stores records and applies company rules. The frontend is the app people use, so the screens available depend on which features the frontend team has connected.

## A day in the field

Imagine Asha sells tea to local shops. Her manager gives her a list of three shops to visit today. Asha checks in at 9 am, opens her route and starts work.

At the first shop, she records her visit and takes an order for 20 packs at ₹60 each. The order is worth ₹1,200. The shop pays ₹600, so Asha records the payment and can see that ₹600 is still due. She sets a reminder to follow up.

At the end of her shift, Asha submits a travel expense and checks out. Her manager can see which shops she visited, review the claim and compare her ₹1,200 in sales with her ₹2,000 daily target. She reached 60% of her goal.

## Who uses it?

- **Employees** record their work, visits, orders and requests.
- **Managers** plan work and review progress for people who report directly to them.
- **Company admins** manage staff, access, settings and company records. Some information has stricter rules. For example, a manager cannot see a team member's payslip.

## What each feature is for

The numbers match the project tracker. You can read the groups in any order.

### Plan and track a working day

| Feature | What people use it for |
| --- | --- |
| 3. Attendance | Set shifts, check in and out, and request a correction if a time is wrong. |
| 5. Tasks | Assign work, set deadlines and check completion using evidence such as a photo. |
| 7. Beat planning | A “beat” is a planned route. Put customer stops in order, repeat a route and compare planned stops with completed visits. |
| 2. GPS tracking | See the last reported location during a shift and estimate distance traveled from location updates. |
| 11. Sites and geofencing | Draw a virtual boundary around a workplace, record entries and exits, and estimate time on site. |
| 13. Push notifications | Alert registered devices about events such as a new task or a leave decision. Delivery requires Firebase setup and a running scheduler. |

### Manage customers, sales and stock

| Feature | What people use it for |
| --- | --- |
| 16. Leads | Track a potential customer, record follow-ups and turn a qualified lead into a customer record. |
| 6. Customer management (CRM) | Keep customer details, visit notes and future meeting plans together so the next person knows what happened. |
| 9. Sales and orders | Choose products, apply allowed discounts, record payments and see how much the customer still owes. |
| 15. Inventory | Record goods received, issued or moved between warehouses and see which products are running low. Sales orders do not automatically reduce stock. |
| 10. Targets | Set daily, weekly or monthly goals for sales, money collected or visits. Compare results with the goal. |
| 12. Dashboard and reports | Review attendance, tasks, visits, expenses and sales in one place, then export results for a meeting. |

### Handle employee requests and pay

| Feature | What people use it for |
| --- | --- |
| 4. Leave | Check days available, request time off and review approvals on a calendar. |
| 8. Expenses | Submit receipts or mileage claims and review them against company rules. |
| 24. Travel | Request a business trip, record an advance and compare it with approved expenses. If the advance was ₹1,000 and expenses were ₹1,250, the company owes ₹250. |
| 14. Payroll | An admin enters salary, overtime, incentives and deductions. The system calculates take-home pay and publishes a payslip for the employee. |
| 26. Helpdesk | Report a problem, assign someone to fix it, discuss it and close or reopen the ticket after a proposed solution. |

Payroll and travel calculations do not transfer money.

### Set up and manage the company

| Feature | What people use it for |
| --- | --- |
| 18. Company registration | Register a company with its first admin and keep its records separate from other companies. |
| 1. Employees and teams | Add employees, group them into teams, choose reporting managers and disable accounts when people leave. |
| 19. Roles and permissions | Limit what an employee or manager can view or change. For example, a sales viewer can read orders without editing them. |
| 25. Audit logs | Admins can check sign-ins and see who attempted a change, when it happened and whether it succeeded. Logs do not contain full edits or passwords. |

## What is planned separately?

Custom forms, a general multi-step approval system, offline syncing, employee document storage, internal chat, advanced analytics and backup and restore are outside this set of 21 modules. The single PHP installer is planned after frontend integration.

For technical details, see the [backend handbook](BACKEND_DOCUMENTATION.md) and [frontend API guide](FRONTEND_API.md). The [feature tracker](unolo_feature_overview.md) also includes proposed work and testing notes.
