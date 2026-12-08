# Ease Bank API

All endpoints live in `api/`. They return JSON like `{"success": true|false, "message": "..."}` plus extra fields.
Errors and status codes stay on the server (written to the PHP error log); the browser only gets a short message.

## How it works
- **Login** is session-based. After `login.php` the browser keeps a session cookie (HttpOnly, SameSite=Strict, 15-minute idle timeout).
- **Passwords and PINs** are stored as BCrypt hashes.
- **Every POST made while logged in** must include `csrf` (the token the page was given). `login.php`, `register.php` and `social_login.php` are the only exceptions.
- **Every query is limited to the logged-in user's account**, so nobody can read or change someone else's data.
- **PIN-protected actions** lock after 3 wrong PINs.

## Accounts
| Endpoint | Method | Body / query | Returns |
|---|---|---|---|
| `register.php` | POST | name, username, email, contact_NO, password, confirm_password, pin, confirm_pin, agree_terms=1 | success, message |
| `login.php` | POST | username, password | success, message |
| `logout.php` | POST | csrf | success |
| `social_login.php` | POST | provider (google or apple), account (sample account key). Demo only | success |
| `set_pin.php` | POST | pin, confirm_pin, csrf. Only if no PIN is set yet | success |
| `balance.php` | GET | none | balance, account_number, name, needs_pin |

## Transfers
| Endpoint | Method | Body / query | Returns |
|---|---|---|---|
| `find_receiver.php` | POST | account_number | name, first_time (scam shield) |
| `transfer.php` | POST | account_number, amount, pin, csrf | creates a **pending** transfer |
| `pending.php` | GET | none | pending[] waiting for me |
| `respond.php` | POST | transaction_id, action (accept or decline), csrf | success, message |
| `history.php` | GET | none | transactions[] (id, amount, status, created_at, direction, kind, other_name) |

## Bills (CRUD module) and payments
| Endpoint | Method | Body / query | Does |
|---|---|---|---|
| `subscriptions.php` | GET | none | **Read** my bills |
| `subscriptions.php` | POST | action=create, name, price, due_date, category, frequency, app_url, csrf | **Create** |
| `subscriptions.php` | POST | action=update, id, name, price, due_date, ..., csrf | **Update** |
| `subscriptions.php` | POST | action=delete, id, csrf | **Delete** |
| `pay_bills.php` | POST | ids (comma separated), pin, csrf | Pays the bills together, all or nothing |
| `checkout_pay.php` | POST | t (checkout token), pin, csrf | Confirms a "Pay with Ease Bank" checkout from a partner app |

## Maintenance
| Endpoint | Method | Does |
|---|---|---|
| `check_dormant.php` | GET (localhost only) | Marks accounts with no activity for 7 days as dormant |
