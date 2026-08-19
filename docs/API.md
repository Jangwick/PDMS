# PDMS API Reference

Base URL: `http://localhost:8000/api`

Authentication: `Authorization: Bearer <sanctum-token>`

## Public endpoints

| Method | Path | Description |
|---|---|---|
| `POST` | `/register` | Register a new user |
| `POST` | `/login` | Authenticate and receive a token |
| `GET`  | `/health` | Health check |

## Auth

| Method | Path | Description |
|---|---|---|
| `GET`  | `/profile` | Get authenticated user, roles, permissions, token |
| `POST` | `/logout` | Revoke current token |
| `POST` | `/refresh` | Refresh token |
| `GET`  | `/user` | Authenticated user from Sanctum |

## Dashboard & reports

| Method | Path | Description |
|---|---|---|
| `GET`  | `/reports/dashboard` | Dashboard counts and average performance score |

## Employees, departments, job positions

| Method | Path | Description |
|---|---|---|
| `GET`  | `/departments` | List departments |
| `POST` | `/departments` | Create department |
| `GET`  | `/departments/{id}` | Get department |
| `PUT`  | `/departments/{id}` | Update department |
| `DELETE` | `/departments/{id}` | Delete department |
| `GET`  | `/job-positions` | List job positions |
| `POST` | `/job-positions` | Create job position |
| `GET`  | `/job-positions/{id}` | Get job position |
| `PUT`  | `/job-positions/{id}` | Update job position |
| `DELETE` | `/job-positions/{id}` | Delete job position |
| `GET`  | `/employees` | List employees |
| `POST` | `/employees` | Create employee |
| `GET`  | `/employees/{id}` | Get employee |
| `PUT`  | `/employees/{id}` | Update employee |
| `DELETE` | `/employees/{id}` | Delete employee |

## Goals & KPIs

| Method | Path | Description |
|---|---|---|
| `GET`  | `/goals` | List goals |
| `POST` | `/goals` | Create goal |
| `GET`  | `/goals/{id}` | Get goal |
| `PUT`  | `/goals/{id}` | Update goal |
| `DELETE` | `/goals/{id}` | Delete goal |
| `POST` | `/goals/{id}/updates` | Add progress update |
| `GET`  | `/kpis` | List KPIs |
| `POST` | `/kpis` | Create KPI |
| `GET`  | `/kpis/{id}` | Get KPI |
| `PUT`  | `/kpis/{id}` | Update KPI |
| `DELETE` | `/kpis/{id}` | Delete KPI |
| `POST` | `/kpis/{id}/measurements` | Add KPI measurement |

## Performance reviews & feedback

| Method | Path | Description |
|---|---|---|
| `GET`  | `/performance-reviews` | List reviews |
| `POST` | `/performance-reviews` | Create review |
| `GET`  | `/performance-reviews/{id}` | Get review |
| `PUT`  | `/performance-reviews/{id}` | Update review |
| `DELETE` | `/performance-reviews/{id}` | Delete review |
| `POST` | `/performance-reviews/{id}/assessors` | Add assessor |
| `POST` | `/performance-reviews/{id}/feedbacks` | Submit feedback |
| `GET`  | `/feedbacks` | List feedback |
| `POST` | `/feedbacks` | Create feedback |
| `GET`  | `/feedbacks/{id}` | Get feedback |
| `PUT`  | `/feedbacks/{id}` | Update feedback |
| `DELETE` | `/feedbacks/{id}` | Delete feedback |

## Competencies

| Method | Path | Description |
|---|---|---|
| `GET`  | `/competency-categories` | List categories |
| `POST` | `/competency-categories` | Create category |
| `GET`  | `/competency-categories/{id}` | Get category |
| `PUT`  | `/competency-categories/{id}` | Update category |
| `DELETE` | `/competency-categories/{id}` | Delete category |
| `GET`  | `/competencies` | List competencies |
| `POST` | `/competencies` | Create competency |
| `GET`  | `/competencies/{id}` | Get competency |
| `PUT`  | `/competencies/{id}` | Update competency |
| `DELETE` | `/competencies/{id}` | Delete competency |
| `GET`  | `/competency-profiles` | List competency profiles |
| `POST` | `/competency-profiles` | Create profile |
| `GET`  | `/competency-profiles/{id}` | Get profile |
| `GET`  | `/competency-profiles/employee/{id}` | Profile for employee |
| `PUT`  | `/competency-profiles/{id}` | Update profile |
| `DELETE` | `/competency-profiles/{id}` | Delete profile |

## Learning

| Method | Path | Description |
|---|---|---|
| `GET`  | `/courses` | List courses |
| `POST` | `/courses` | Create course |
| `GET`  | `/courses/{id}` | Get course |
| `PUT`  | `/courses/{id}` | Update course |
| `DELETE` | `/courses/{id}` | Delete course |
| `GET`  | `/courses/{id}/modules` | List modules |
| `POST` | `/courses/{id}/modules` | Add module |
| `GET`  | `/learning/courses` | Available courses |
| `POST` | `/learning/enroll` | Enroll in a course |
| `POST` | `/learning/complete-lesson` | Mark lesson complete |
| `GET`  | `/learning/progress` | Learning progress |

## Training

| Method | Path | Description |
|---|---|---|
| `GET`  | `/trainings` | List trainings |
| `POST` | `/trainings` | Create training |
| `GET`  | `/trainings/{id}` | Get training |
| `PUT`  | `/trainings/{id}` | Update training |
| `DELETE` | `/trainings/{id}` | Delete training |
| `GET`  | `/trainings/{id}/sessions` | List sessions |
| `POST` | `/trainings/{id}/sessions` | Add session |
| `GET`  | `/training-sessions` | List training sessions |
| `POST` | `/training-sessions` | Create training session |
| `GET`  | `/training-sessions/{id}` | Get session |
| `PUT`  | `/training-sessions/{id}` | Update session |
| `DELETE` | `/training-sessions/{id}` | Delete session |
| `POST` | `/training-sessions/{id}/attendance` | Mark attendance |
| `GET`  | `/training-sessions/{id}/attendees` | Get attendees |
| `POST` | `/training-sessions/{id}/evaluations` | Submit evaluation |

## Recognition

| Method | Path | Description |
|---|---|---|
| `GET`  | `/badges` | List badges |
| `POST` | `/badges` | Create badge |
| `GET`  | `/badges/{id}` | Get badge |
| `PUT`  | `/badges/{id}` | Update badge |
| `DELETE` | `/badges/{id}` | Delete badge |
| `GET`  | `/recognitions` | List recognitions |
| `POST` | `/recognitions` | Create recognition |
| `GET`  | `/recognitions/{id}` | Get recognition |
| `PUT`  | `/recognitions/{id}` | Update recognition |
| `DELETE` | `/recognitions/{id}` | Delete recognition |
| `POST` | `/recognitions/{id}/approve` | Approve recognition |
| `POST` | `/recognitions/{id}/reject` | Reject recognition |

## Succession

| Method | Path | Description |
|---|---|---|
| `GET`  | `/succession-positions` | List critical positions |
| `POST` | `/succession-positions` | Create position |
| `GET`  | `/succession-positions/{id}` | Get position |
| `PUT`  | `/succession-positions/{id}` | Update position |
| `DELETE` | `/succession-positions/{id}` | Delete position |
| `GET`  | `/succession-positions/{id}/match` | Match candidates |
| `GET`  | `/successors` | List successors |
| `POST` | `/successors` | Create successor record |
| `POST` | `/successors/candidate` | Add candidate |
| `GET`  | `/successors/{id}` | Get successor |
| `PUT`  | `/successors/{id}` | Update successor |
| `PUT`  | `/successors/{id}/readiness` | Update readiness |
| `DELETE` | `/successors/candidate/{id}` | Remove candidate |
| `GET`  | `/career-plans` | List career plans |
| `POST` | `/career-plans` | Create career plan |
| `GET`  | `/career-plans/{id}` | Get career plan |
| `PUT`  | `/career-plans/{id}` | Update career plan |
| `DELETE` | `/career-plans/{id}` | Delete career plan |

## AI & analytics

| Method | Path | Description |
|---|---|---|
| `GET`  | `/ai/analyze/{employee}` | Analyze employee performance |
| `GET`  | `/ai/successor/{employee}/{successionPosition}` | Score successor fit |

## Notifications

| Method | Path | Description |
|---|---|---|
| `GET`  | `/notifications` | List notifications |
| `GET`  | `/notifications/unread-count` | Get unread count |
| `PATCH` | `/notifications/mark-all-as-read` | Mark all as read |
| `PATCH` | `/notifications/{id}/read` | Mark as read |
| `DELETE` | `/notifications/{id}` | Delete notification |

## Common response patterns

All API responses are JSON. Successful CRUD actions typically return the created or updated resource. Collection endpoints return arrays.

Authentication errors return `401 Unauthorized`. Validation errors return `422 Unprocessable Entity` with a `message` and `errors` object.

## Example login request

```bash
curl -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"hr.admin@example.com","password":"password"}'
```

## Example authenticated request

```bash
curl http://localhost:8000/api/employees \
  -H "Authorization: Bearer <token>"
```
