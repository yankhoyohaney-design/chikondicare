/**
 * Side menu. Each item is shown only to the listed roles.
 * Paths are frontend routes (after the # in the address bar).
 */
const A = 'admin', R = 'receptionist', H = 'attendant', D = 'doctor';

export const NAV = [
    { label: 'Dashboard', path: '/', icon: 'speedometer2', roles: [A, R, H, D] },

    { heading: 'Front desk', roles: [R, H, A] },
    { label: 'Patients',         path: '/patients',           icon: 'person-vcard',  roles: [H, R, A] },
    { label: 'Appointments',     path: '/appointments',       icon: 'calendar3',     roles: [R, A] },
    { label: 'Book appointment', path: '/appointments/book',  icon: 'calendar-plus', roles: [R] },
    { label: 'Daily lists',      path: '/appointments/daily', icon: 'list-columns',  roles: [R, A] },
    { label: 'Check-in',         path: '/checkin',            icon: 'person-check',  roles: [H] },
    { label: 'Take payment',     path: '/payments/pending',   icon: 'cash-stack',    roles: [H] },
    { label: 'Payments',         path: '/payments',           icon: 'receipt',       roles: [H, A] },

    { heading: 'Clinical', roles: [D] },
    { label: "Today's patients", path: '/consultations',      icon: 'clipboard2-pulse', roles: [D] },
    { label: 'My appointments',  path: '/appointments',       icon: 'calendar-day',     roles: [D] },
    { label: 'My daily list',    path: '/appointments/daily', icon: 'list-columns',     roles: [D] },
    { label: 'My patients',      path: '/records',            icon: 'folder2-open',     roles: [D] },

    { heading: 'Administration', roles: [A] },
    { label: 'Staff accounts',  path: '/admin/staff',      icon: 'people',       roles: [A] },
    { label: 'Doctors',         path: '/admin/doctors',    icon: 'person-badge', roles: [A] },
    { label: 'Medicines',       path: '/admin/medicines',  icon: 'capsule',      roles: [A] },
    { label: 'Fees',            path: '/admin/fees',       icon: 'tags',         roles: [A] },
    { label: 'Clinic settings', path: '/admin/settings',   icon: 'sliders',      roles: [A] },
    { label: 'Audit log',       path: '/admin/audit-logs', icon: 'shield-check', roles: [A] },
];
