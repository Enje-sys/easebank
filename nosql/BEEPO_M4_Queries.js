// =====================================================================
// GROUP BEEPO | EaseBank | DBSYS32 Final Project
// MILESTONE 4: NoSQL on MongoDB Atlas
//
// Database:   easebank
// Collection: activity_logs   (user activity logs and notifications)
//
// HOW TO RUN (mongosh prompts for the password; it is never stored here):
//   mongosh "mongodb+srv://<your-cluster>.mongodb.net/" --username <your-user> --file BEEPO_M4_Queries.js
// Or open the "Shell" in Atlas / MongoDB Compass and paste one section at a time.
//
// Do NOT write your Atlas password or full connection string in this file.
// Placeholder used in screenshots: mongodb+srv://beepo:********@<cluster>.mongodb.net
//
// DESIGN
//  - Different event types have different fields (flexible schema).
//  - "device" is an embedded sub-document; "tags" and "alerts" are embedded arrays.
//  - user_id and acc_id REFERENCE the MySQL users and accounts tables.
//  - No passwords, PINs or balances are ever stored in MongoDB.
// =====================================================================

const dbase = db.getSiblingDB('easebank');
const logs = dbase.activity_logs;

// Start clean so the script can be run again.
logs.drop();

// ---------------------------------------------------------------------
// Q1. INSERT: insertMany with 20 documents (fields differ per event type)
// ---------------------------------------------------------------------
print('--- Q1: insertMany ---');
const r1 = logs.insertMany([
    { user_id: 2, acc_id: 2, event_type: 'LOGIN', timestamp: ISODate("2026-11-20T08:15:00Z"), ip: '112.198.10.21', device: { type: 'mobile', os: 'Android 14', browser: 'Chrome' }, location: 'Cebu City, PH', tags: ['new_device'] },
    { user_id: 3, acc_id: 3, event_type: 'LOGIN', timestamp: ISODate("2026-11-20T09:02:00Z"), ip: '120.28.44.7', device: { type: 'desktop', os: 'Windows 11', browser: 'Edge' }, location: 'Manila, PH' },
    { user_id: 2, acc_id: 2, event_type: 'TRANSFER', timestamp: ISODate("2026-11-20T09:30:00Z"), ip: '112.198.10.21', device: { type: 'mobile', os: 'Android 14', browser: 'Chrome' }, amount: 500, to_acc_id: 3, note: 'Lunch', tags: [] },
    { user_id: 5, acc_id: 5, event_type: 'TRANSFER', timestamp: ISODate("2026-11-21T10:10:00Z"), ip: '49.145.2.90', device: { type: 'desktop', os: 'macOS 14', browser: 'Safari' }, amount: 2000, to_acc_id: 2, tags: ['high_value'] },
    { user_id: 10, acc_id: 10, event_type: 'TRANSFER', timestamp: ISODate("2026-11-21T11:45:00Z"), ip: '180.190.5.33', device: { type: 'mobile', os: 'iOS 17', browser: 'Safari' }, amount: 750, to_acc_id: 8, note: 'Project', tags: [] },
    { user_id: 2, acc_id: 2, event_type: 'TRANSFER', timestamp: ISODate("2026-11-22T13:20:00Z"), ip: '112.198.10.21', device: { type: 'mobile', os: 'Android 14', browser: 'Chrome' }, amount: 1200, to_acc_id: 5, note: 'Groceries', tags: ['high_value'] },
    { user_id: 2, acc_id: 2, event_type: 'BILL_PAID', timestamp: ISODate("2026-11-22T14:00:00Z"), ip: '112.198.10.21', device: { type: 'mobile', os: 'Android 14', browser: 'Chrome' }, sub_id: 1, provider: 'Spotify', amount: 149 },
    { user_id: 4, acc_id: 4, event_type: 'BILL_PAID', timestamp: ISODate("2026-11-23T08:40:00Z"), ip: '110.54.12.8', device: { type: 'desktop', os: 'Windows 10', browser: 'Chrome' }, sub_id: 3, provider: 'Netflix', amount: 549 },
    { user_id: 6, acc_id: 6, event_type: 'BILL_PAID', timestamp: ISODate("2026-11-23T15:25:00Z"), ip: '175.176.3.14', device: { type: 'mobile', os: 'Android 13', browser: 'Firefox' }, sub_id: 5, provider: 'Canva', amount: 499 },
    { user_id: 8, acc_id: 8, event_type: 'FAILED_PIN', timestamp: ISODate("2026-11-24T07:05:00Z"), ip: '202.90.1.55', device: { type: 'mobile', os: 'Android 14', browser: 'Chrome' }, attempts_left: 2 },
    { user_id: 8, acc_id: 8, event_type: 'FAILED_PIN', timestamp: ISODate("2026-11-24T07:06:00Z"), ip: '202.90.1.55', device: { type: 'mobile', os: 'Android 14', browser: 'Chrome' }, attempts_left: 1 },
    { user_id: 8, acc_id: 8, event_type: 'FAILED_PIN', timestamp: ISODate("2026-11-24T07:07:00Z"), ip: '202.90.1.55', device: { type: 'mobile', os: 'Android 14', browser: 'Chrome' }, attempts_left: 0, alerts: [{ code: 'ACCOUNT_LOCKED', message: 'Account locked after 3 wrong PIN attempts' }] },
    { user_id: 11, acc_id: 11, event_type: 'ACCOUNT_FROZEN', timestamp: ISODate("2026-11-24T09:00:00Z"), by_admin_id: 1, reason: 'Suspicious activity', alerts: [{ code: 'FROZEN', message: 'Account frozen by administrator' }] },
    { user_id: 2, acc_id: 2, event_type: 'NOTIFICATION', timestamp: ISODate("2026-11-25T06:00:00Z"), channel: 'in_app', title: 'Bill due soon', message: 'Disney+ is due on Dec 10', read: false },
    { user_id: 3, acc_id: 3, event_type: 'NOTIFICATION', timestamp: ISODate("2026-11-25T06:00:00Z"), channel: 'in_app', title: 'Bill due soon', message: 'Premium Duo is due on Dec 12', read: false },
    { user_id: 9, acc_id: 9, event_type: 'NOTIFICATION', timestamp: ISODate("2026-11-25T06:05:00Z"), channel: 'email', title: 'Low balance', message: 'Your balance is below your next bill', read: true },
    { user_id: 2, acc_id: 2, event_type: 'LOGOUT', timestamp: ISODate("2026-11-25T18:30:00Z"), ip: '112.198.10.21', device: { type: 'mobile', os: 'Android 14', browser: 'Chrome' } },
    { user_id: 5, acc_id: 5, event_type: 'LOGIN', timestamp: ISODate("2026-11-26T02:12:00Z"), ip: '103.5.77.9', device: { type: 'desktop', os: 'macOS 14', browser: 'Safari' }, location: 'Singapore', tags: ['new_device', 'foreign_ip'], alerts: [{ code: 'FOREIGN_LOGIN', message: 'Login from outside the Philippines' }] },
    { user_id: 3, acc_id: 3, event_type: 'TRANSFER', timestamp: ISODate("2026-11-26T12:00:00Z"), ip: '120.28.44.7', device: { type: 'desktop', os: 'Windows 11', browser: 'Edge' }, amount: 250, to_acc_id: 4, note: 'Load', tags: [] },
    { user_id: 7, acc_id: 7, event_type: 'BILL_PAID', timestamp: ISODate("2026-11-26T16:45:00Z"), ip: '124.6.9.101', device: { type: 'mobile', os: 'iOS 17', browser: 'Safari' }, sub_id: 6, provider: 'Globe', amount: 50 }
]);
printjson({ acknowledged: r1.acknowledged, insertedCount: Object.keys(r1.insertedIds).length });
print('Total documents in activity_logs: ' + logs.countDocuments({}));

// ---------------------------------------------------------------------
// Q2. FIND with a filter and a comparison operator ($gt)
//     Transfers of more than 1000
// ---------------------------------------------------------------------
print('--- Q2: find with filter and $gt ---');
printjson(logs.find({ event_type: 'TRANSFER', amount: { $gt: 1000 } }, { _id: 0, user_id: 1, amount: 1, to_acc_id: 1, timestamp: 1 }).toArray());

// ---------------------------------------------------------------------
// Q3. FIND with a comparison ($gte) and logical operators ($and, $or)
//     Transfers or bill payments of 500 or more
// ---------------------------------------------------------------------
print('--- Q3: find with $and, $or and $gte ---');
printjson(logs.find({
  $and: [
    { amount: { $gte: 500 } },
    { $or: [{ event_type: 'TRANSFER' }, { event_type: 'BILL_PAID' }] }
  ]
}, { _id: 0, user_id: 1, event_type: 1, amount: 1 }).toArray());

// ---------------------------------------------------------------------
// Q4. FIND with $or on one user
//     Logins and transfers of user 2
// ---------------------------------------------------------------------
print('--- Q4: find with $and and $or on user 2 ---');
printjson(logs.find({
  $and: [
    { user_id: 2 },
    { $or: [{ event_type: 'LOGIN' }, { event_type: 'TRANSFER' }] }
  ]
}, { _id: 0, user_id: 1, event_type: 1, timestamp: 1 }).toArray());

// ---------------------------------------------------------------------
// Q5. SORT: transfers from the largest to the smallest amount
// ---------------------------------------------------------------------
print('--- Q5: sort ---');
printjson(logs.find({ event_type: 'TRANSFER' }, { _id: 0, user_id: 1, amount: 1 }).sort({ amount: -1 }).toArray());

// ---------------------------------------------------------------------
// Q6. LIMIT and SKIP (pagination), 5 per page, newest first
// ---------------------------------------------------------------------
print('--- Q6a: page 1 (limit 5) ---');
printjson(logs.find({}, { _id: 0, user_id: 1, event_type: 1, timestamp: 1 }).sort({ timestamp: -1, _id: -1 }).limit(5).toArray());
print('--- Q6b: page 2 (skip 5, limit 5) ---');
printjson(logs.find({}, { _id: 0, user_id: 1, event_type: 1, timestamp: 1 }).sort({ timestamp: -1, _id: -1 }).skip(5).limit(5).toArray());

// ---------------------------------------------------------------------
// Q7. EMBEDDED sub-document and ARRAY queries
// ---------------------------------------------------------------------
print('--- Q7a: embedded sub-document (device.type = mobile) ---');
printjson(logs.find({ 'device.type': 'mobile' }, { _id: 0, user_id: 1, event_type: 1, device: 1 }).toArray());
print('--- Q7b: array (tags contains high_value) ---');
printjson(logs.find({ tags: 'high_value' }, { _id: 0, user_id: 1, event_type: 1, amount: 1, tags: 1 }).toArray());

// ---------------------------------------------------------------------
// Q8. UPDATE: updateOne marks one notification as read
// ---------------------------------------------------------------------
print('--- Q8: updateOne ---');
printjson(logs.updateOne(
  { event_type: 'NOTIFICATION', user_id: 2, read: false },
  { $set: { read: true, read_at: new Date() } }
));
printjson(logs.find({ event_type: 'NOTIFICATION', user_id: 2 }, { _id: 0, user_id: 1, title: 1, read: 1 }).toArray());

// ---------------------------------------------------------------------
// Q9. UPDATE: updateMany adds a review flag to all failed PIN events of user 8
// ---------------------------------------------------------------------
print('--- Q9: updateMany ---');
printjson(logs.updateMany(
  { event_type: 'FAILED_PIN', user_id: 8 },
  { $set: { reviewed: true } }
));
printjson(logs.find({ event_type: 'FAILED_PIN', user_id: 8 }, { _id: 0, attempts_left: 1, reviewed: 1 }).toArray());

// ---------------------------------------------------------------------
// Q10. DELETE: deleteOne removes the read low-balance notification of user 9
// ---------------------------------------------------------------------
print('--- Q10: deleteOne ---');
printjson(logs.deleteOne({ event_type: 'NOTIFICATION', user_id: 9, read: true }));
print('Documents left: ' + logs.countDocuments({}));

// ---------------------------------------------------------------------
// Q11. AGGREGATE (report): number of events per type
// ---------------------------------------------------------------------
print('--- Q11: aggregate (events per type) ---');
printjson(logs.aggregate([
  { $group: { _id: '$event_type', total: { $sum: 1 } } },
  { $sort: { total: -1, _id: 1 } }
]).toArray());
