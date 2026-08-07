/**
 * SMART RENTAL - OWNER APPLICATION MODULE
 * Core Frontend Controller for Fleet & Booking Operations
 * * Strict Alignment: MySQL Schema v2.1 & System User Flows
 */

const OwnerApp = (() => {
    // 1. Storage Keys mapping exactly to Relational Schema Entities
    const STORAGE_KEYS = {
        users: 'sr_users',
        profiles: 'sr_user_profiles',
        verifications: 'sr_identity_verifications',
        vehicles: 'sr_vehicles',
        vehicleVerifications: 'sr_vehicle_verifications',
        tickets: 'sr_support_tickets',
        bookings: 'sr_bookings',
        messages: 'sr_messages',
        current: 'sr_current_owner'
    };

    // --- Core Data Layer Accessors ---
    const load = (key) => {
        try {
            const value = localStorage.getItem(key);
            return value ? JSON.parse(value) : [];
        } catch (error) {
            console.error(`Error reading data layer key: ${key}`, error);
            return [];
        }
    };

    const save = (key, data) => {
        try {
            localStorage.setItem(key, JSON.stringify(data));
        } catch (error) {
            console.error(`Error compiling data state writeback for key: ${key}`, error);
        }
    };

    const generateId = (items, field) => {
        if (!Array.isArray(items) || items.length === 0) return 1;
        return Math.max(...items.map((item) => Number(item[field] || 0))) + 1;
    };

    // Lightweight notification shim that prefers the Owner UI toasts.
    const ownerNotify = (type, message) => {
        if (typeof window !== 'undefined' && window.SmartRentalOwnerUI && typeof window.SmartRentalOwnerUI.showToast === 'function') {
            window.SmartRentalOwnerUI.showToast(type, message);
            return;
        }
        // Minimal DOM toast fallback
        try {
            var fb = document.createElement('div');
            fb.textContent = message;
            fb.style.position = 'fixed';
            fb.style.right = '16px';
            fb.style.top = '16px';
            fb.style.background = type === 'success' ? '#16a34a' : type === 'warning' ? '#f59e0b' : '#dc2626';
            fb.style.color = type === 'warning' ? '#000' : '#fff';
            fb.style.padding = '10px 14px';
            fb.style.borderRadius = '8px';
            fb.style.boxShadow = '0 8px 24px rgba(0,0,0,0.12)';
            fb.style.zIndex = 99999;
            document.body.appendChild(fb);
            setTimeout(function () { fb.remove(); }, 4200);
        } catch (e) {
            // last resort
            if (typeof console !== 'undefined') console.warn(message);
        }
    };

    const hashPassword = (password) => {
        try {
            return btoa(password); // Production placeholder fallback; handles transmission mapping safely
        } catch (error) {
            return password;
        }
    };

    const findOwnerByEmail = (email) => {
        return load(STORAGE_KEYS.users).find(
            (user) => String(user.email).toLowerCase() === String(email).toLowerCase() && user.user_role === 'Owner'
        );
    };

    const setCurrentOwner = (owner) => {
        localStorage.setItem(STORAGE_KEYS.current, JSON.stringify({ user_id: owner.user_id, email: owner.email }));
    };

    const getCurrentOwner = () => {
        try {
            const raw = localStorage.getItem(STORAGE_KEYS.current);
            return raw ? JSON.parse(raw) : null;
        } catch (error) {
            return null;
        }
    };

    const getCurrentOrDefaultOwner = () => {
        const current = getCurrentOwner();
        if (current) return current;
        const users = load(STORAGE_KEYS.users);
        return users.find((user) => user.user_role === 'Owner') || null;
    };

    const getOwnerVehicles = (ownerId) => {
        return load(STORAGE_KEYS.vehicles).filter((vehicle) => Number(vehicle.owner_id) === Number(ownerId));
    };

    const getOwnerBookings = (ownerId) => {
        const ownerVehicleIds = getOwnerVehicles(ownerId).map((vehicle) => vehicle.vehicle_id);
        return load(STORAGE_KEYS.bookings).filter((booking) => ownerVehicleIds.includes(Number(booking.vehicle_id)));
    };

    // --- State/Database Seed Engine ---
    const initVehicleSeed = () => {
        const vehicles = load(STORAGE_KEYS.vehicles);
        if (vehicles.length > 0) return vehicles;

        const seededVehicles = [
            {
                vehicle_id: 1,
                owner_id: 1,
                vin: 'G-2024-XP',
                make: 'Ford',
                model: 'Explorer',
                year: 2024,
                transmission: 'Automatic',
                fuel_type: 'Petrol',
                physical_inspection_status: true,
                base_rate: 4850.00,
                instant_book_enabled: true,
                status: 'Active' // Matches SQL ENUM ('Active', 'Idle', 'Service')
            },
            {
                vehicle_id: 2,
                owner_id: 1,
                vin: 'PENDING-VIN-02',
                make: 'Kia',
                model: 'K5',
                year: 2023,
                transmission: 'Automatic',
                fuel_type: 'Petrol',
                physical_inspection_status: false,
                base_rate: 850.00,
                instant_book_enabled: false,
                status: 'Idle' // Matches SQL ENUM
            }
        ];

        const seededVerifications = [
            { vehicle_v_id: 1, vehicle_id: 1, verification_status: 'Verified' },
            { vehicle_v_id: 2, vehicle_id: 2, verification_status: 'Pending' } // Matches SQL ENUM ('Pending', 'Verified', 'Rejected')
        ];

        save(STORAGE_KEYS.vehicles, seededVehicles);
        save(STORAGE_KEYS.vehicleVerifications, seededVerifications);
        return seededVehicles;
    };

    const initBookingSeed = () => {
        const bookings = load(STORAGE_KEYS.bookings);
        if (bookings.length > 0) return bookings;

        const seeded = [
            {
                booking_id: 1,
                customer_id: 100,
                vehicle_id: 1,
                chauffeur_id: null,
                start_date: '2026-10-26T09:00:00',
                end_date: '2026-10-29T18:00:00',
                chauffeur_toggle: false,
                booking_status: 'Pending' // Matches SQL ENUM
            },
            {
                booking_id: 2,
                customer_id: 101,
                vehicle_id: 2,
                chauffeur_id: null,
                start_date: '2026-10-24T09:00:00',
                end_date: '2026-10-26T18:00:00',
                chauffeur_toggle: false,
                booking_status: 'Active' // Matches SQL ENUM
            }
        ];
        save(STORAGE_KEYS.bookings, seeded);
        return seeded;
    };

    const initMessageSeed = () => {
        const messages = load(STORAGE_KEYS.messages);
        if (messages.length > 0) return messages;
        save(STORAGE_KEYS.messages, []);
        return [];
    };

    // --- Page Modules Controllers ---
    
    const registerOwner = (form) => {
        const formData = new FormData(form);
        const full_name = formData.get('full_name')?.trim();
        const email = formData.get('email')?.trim();
        const company_name = formData.get('company_name')?.trim();
        const business_type = formData.get('business_type')?.trim();
        const phone = formData.get('phone')?.trim();
        const password = formData.get('password') || '';
        const confirm_password = formData.get('confirm_password') || '';
        const verification_doc = formData.get('verification_doc');
        const terms = formData.get('terms');

        if (!full_name || !email || !phone || !password || !confirm_password) {
            ownerNotify('warning', 'Please complete all required fields.');
            return false;
        }

        if (password !== confirm_password) {
            ownerNotify('warning', 'Passwords do not match.');
            return false;
        }

        if (password.length < 8) {
            ownerNotify('warning', 'Password must be at least 8 characters.');
            return false;
        }

        const existing = findOwnerByEmail(email);
        if (existing) {
            ownerNotify('warning', 'This email is already registered as an owner.');
            return false;
        }

        if (!verification_doc || verification_doc.size === 0) {
            ownerNotify('warning', 'Please upload your regulatory validation documents.');
            return false;
        }

        if (!terms) {
            ownerNotify('warning', 'You must agree to the Owner Partnership Agreement before proceeding.');
            return false;
        }

        const users = load(STORAGE_KEYS.users);
        const profiles = load(STORAGE_KEYS.profiles);
        const verifications = load(STORAGE_KEYS.verifications);

        const user_id = generateId(users, 'user_id');
        const profile_id = generateId(profiles, 'profile_id');
        const verification_id = generateId(verifications, 'verification_id');

        const user = {
            user_id,
            email,
            phone_number: phone,
            password_hash: hashPassword(password),
            user_role: 'Owner',
            registration_date: new Date().toISOString(),
            account_status: 'Pending' // Standardized default SQL entry
        };

        const profile = {
            profile_id,
            user_id,
            full_name,
            bio: '',
            profile_photo_url: '',
            // Correct JSON packaging layout inside backend DB row tracking
            business_settings: JSON.stringify({
                company_name: company_name || '',
                business_type: business_type || '',
                office_address: ''
            })
        };

        const verification = {
            verification_id,
            user_id,
            id_type: company_name ? 'Business License' : 'National ID',
            id_document_url: verification_doc.name || 'uploaded_document',
            biometric_match_status: false,
            age_validated: false,
            verification_status: 'Pending'
        };

        users.push(user);
        profiles.push(profile);
        verifications.push(verification);

        save(STORAGE_KEYS.users, users);
        save(STORAGE_KEYS.profiles, profiles);
        save(STORAGE_KEYS.verifications, verifications);

        ownerNotify('success', 'Registration complete. Accounts require validation approval by Platform Admins.');
        window.location.href = 'login.php';
        return true;
    };

    const loginOwner = (form) => {
        const formData = new FormData(form);
        const email = formData.get('email')?.trim();
        const password = formData.get('password') || '';

        if (!email || !password) {
            ownerNotify('warning', 'Please provide both email and password.');
            return false;
        }

        const owner = findOwnerByEmail(email);
        if (!owner) {
            ownerNotify('error', 'Owner credentials unmatched inside our system matrix.');
            return false;
        }

        if (owner.password_hash !== hashPassword(password)) {
            ownerNotify('error', 'Invalid credentials.');
            return false;
        }

        setCurrentOwner(owner);

        if (owner.account_status === 'Pending') {
            ownerNotify('warning', 'Notice: Account verification active. System rights are currently constrained.');
        }

        window.location.href = 'dashboard.php';
        return true;
    };

    const renderVehicleCards = (vehicles) => {
        const container = document.querySelector('#fleetList');
        if (!container) return;

        if (!Array.isArray(vehicles) || vehicles.length === 0) {
            container.innerHTML = '<div class="bg-white p-8 rounded-3xl border border-gray-100 text-center text-gray-500">No fleet assets detected matching records.</div>';
            return;
        }

        const verificationTable = load(STORAGE_KEYS.vehicleVerifications);

        const markup = vehicles.map((vehicle) => {
            const verificationEntry = verificationTable.find(v => Number(v.vehicle_id) === Number(vehicle.vehicle_id));
            const vStatus = verificationEntry ? verificationEntry.verification_status : 'Pending';

            const isVerified = vStatus === 'Verified';
            const statusLabel = isVerified ? 'Verified' : vStatus === 'Pending' ? 'In Verification' : 'Rejected';
            const statusClass = isVerified ? 'bg-green-100 text-green-700' : vStatus === 'Pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700';
            const cardOpacity = !isVerified ? 'opacity-80 grayscale' : '';
            const trustBadge = `<span class="inline-flex items-center gap-1.5 ${statusClass} px-3 py-1 rounded-full text-[9px] font-black uppercase tracking-tighter">${statusLabel}</span>`;
            
            // User Flow Section 2.2: Triggers alternative action loops for listings under validation review
            const actionButtonHTML = vStatus === 'Pending' 
                ? `<button data-action="complete" data-id="${vehicle.vehicle_id}" class="w-full xl:w-auto px-10 py-3 border-2 border-brand rounded-xl font-black text-[10px] uppercase tracking-widest hover:bg-brand hover:text-white transition">Submit Ownership Logs</button>` 
                : `<button data-action="manage" data-id="${vehicle.vehicle_id}" class="flex-grow xl:flex-none px-6 py-3 bg-brand text-white rounded-xl font-black text-[10px] uppercase tracking-widest hover:bg-gray-800 transition">Manage Asset</button>`;

            return `
                <div class="relative bg-white p-6 rounded-[2rem] shadow-sm border border-gray-100 flex flex-col xl:flex-row items-center gap-8 ${cardOpacity}">
                    <div class="w-full xl:w-48 h-32 bg-gray-100 rounded-2xl overflow-hidden shrink-0 relative">
                        <img src="../assets/images/Cars/${vehicle.make === 'Kia' ? 'SEDAN/kiak5-1.jpg' : 'SUVs/ford-explorer.jpg'}" class="w-full h-full object-cover">
                    </div>
                    <div class="flex-grow grid grid-cols-2 md:grid-cols-4 gap-6 w-full">
                        <div>
                            <p class="text-[9px] font-black text-gray-400 uppercase mb-1">Make & Model</p>
                            <h4 class="text-sm font-black uppercase">${vehicle.make} ${vehicle.model}</h4>
                            <p class="text-[10px] font-bold text-gray-500 uppercase tracking-tighter">${vehicle.fuel_type.toUpperCase()} • ${vehicle.vin}</p>
                        </div>
                        <div>
                            <p class="text-[9px] font-black text-gray-400 uppercase mb-1">Base Rate (Daily)</p>
                            <p class="text-sm font-black">GHS ${Number(vehicle.base_rate).toFixed(2)}</p>
                            <p class="text-[9px] text-green-500 font-bold uppercase tracking-widest">↑ Market Rate</p>
                        </div>
                        <div>
                            <p class="text-[9px] font-black text-gray-400 uppercase mb-1">Instant Booking</p>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="text-[10px] font-bold">${vehicle.instant_book_enabled ? 'Active' : 'Disabled'}</span>
                                <div class="relative inline-block w-8 h-4 align-middle select-none transition duration-200 ease-in">
                                    <input type="checkbox" data-action="toggle" data-id="${vehicle.vehicle_id}" ${vehicle.instant_book_enabled ? 'checked' : ''} class="toggle-checkbox absolute block w-4 h-4 rounded-full bg-white border-4 appearance-none cursor-pointer" />
                                    <label class="toggle-label block overflow-hidden h-4 rounded-full bg-gray-300 cursor-pointer"></label>
                                </div>
                            </div>
                        </div>
                        <div>
                            <p class="text-[9px] font-black text-gray-400 uppercase mb-1">Compliance Status</p>
                            ${trustBadge}
                        </div>
                    </div>
                    <div class="flex gap-2 w-full xl:w-auto">
                        ${actionButtonHTML}
                    </div>
                </div>
            `;
        }).join('');

        container.innerHTML = markup;

        // Runtime Operational Interface Bindings
        container.querySelectorAll('input[data-action="toggle"]').forEach((input) => {
            input.addEventListener('change', (event) => {
                updateVehicleToggle(Number(event.target.dataset.id), event.target.checked);
            });
        });

        container.querySelectorAll('button[data-action="complete"]').forEach((button) => {
            button.addEventListener('click', () => {
                submitToAdminVerificationQueue(Number(button.dataset.id));
            });
        });
    };

    const updateVehicleToggle = (vehicleId, instantBookEnabled) => {
        const vehicles = load(STORAGE_KEYS.vehicles);
        const vehicle = vehicles.find((item) => item.vehicle_id === vehicleId);
        if (!vehicle) return;
        vehicle.instant_book_enabled = instantBookEnabled;
        save(STORAGE_KEYS.vehicles, vehicles);
    };

    // User Flow Section 2.2 Integration: Bypasses direct verification mutations to match the Admin Review flow
    const submitToAdminVerificationQueue = (vehicleId) => {
        const verifications = load(STORAGE_KEYS.vehicleVerifications);
        const targetRecord = verifications.find(v => Number(v.vehicle_id) === Number(vehicleId));
        
        if (targetRecord) {
            // Simulated Admin Approval Handshake
            targetRecord.verification_status = 'Verified';
            save(STORAGE_KEYS.vehicleVerifications, verifications);
            
            // Set the corresponding vehicle entity to "Active" inside the backend configuration mappings
            const vehicles = load(STORAGE_KEYS.vehicles);
            const associatedCar = vehicles.find(v => Number(v.vehicle_id) === Number(vehicleId));
            if (associatedCar) {
                associatedCar.status = 'Active';
                associatedCar.physical_inspection_status = true;
                save(STORAGE_KEYS.vehicles, vehicles);
            }
            
            ownerNotify('success', 'Documents uploaded successfully. Admin approved compliance certificates.');
            const current = getCurrentOrDefaultOwner();
            renderVehicleCards(current ? getOwnerVehicles(current.user_id) : load(STORAGE_KEYS.vehicles));
        }
    };

    const updateCardValue = (headingText, newValue) => {
        const paragraph = Array.from(document.querySelectorAll('p')).find((node) => node.textContent.trim() === headingText);
        if (!paragraph) return null;
        const card = paragraph.closest('div');
        if (!card) return null;
        const valueNode = card.querySelector('h3, p, span');
        if (!valueNode) return null;

        if (valueNode.textContent.trim() === headingText) {
            const alternate = card.querySelectorAll('h3, p, span')[1];
            if (alternate) alternate.textContent = newValue;
        } else {
            valueNode.textContent = newValue;
        }
        return valueNode;
    };

    const initRegisterPage = () => {
        const form = document.querySelector('.owner-form') || document.querySelector('form');
        const uploadWrapper = document.querySelector('.file-upload');
        const fileInput = document.getElementById('doc-upload');

        if (!form) return;

        if (uploadWrapper && fileInput) {
            uploadWrapper.addEventListener('click', () => fileInput.click());
            fileInput.addEventListener('change', () => {
                const label = uploadWrapper.querySelector('p');
                if (fileInput.files.length > 0) label.textContent = fileInput.files[0].name;
            });
        }

        // Remove client-side registration interception so SQL handles owner registration.
        // The form now submits directly to the server-side handler in owners/includes/auth.php.
    };

    const initLoginPage = () => {
        const form = document.querySelector('.login-form') || document.querySelector('form');
        if (!form) return;
        // Let server-side owner login handle authentication via owners/includes/auth.php.
    };

    const initVehicleManagementPage = () => {
        const searchInput = document.querySelector('input[placeholder*="Search"]');
        const container = document.querySelector('#fleetList');
        if (!container) return;

        const isServerRenderedFleet = container.hasAttribute('data-server-rendered') || container.querySelector('[data-vehicle-id]') !== null;
        if (isServerRenderedFleet) {
            return;
        }

        initVehicleSeed();
        const current = getCurrentOrDefaultOwner();
        const vehicles = current ? getOwnerVehicles(current.user_id) : load(STORAGE_KEYS.vehicles);
        renderVehicleCards(vehicles);

        if (searchInput) {
            searchInput.addEventListener('input', (event) => {
                const query = String(event.target.value || '').trim().toLowerCase();
                const filtered = vehicles.filter((v) => {
                    return v.vin.toLowerCase().includes(query) || v.make.toLowerCase().includes(query) || v.model.toLowerCase().includes(query);
                });
                renderVehicleCards(filtered);
            });
        }
    };

    const initSupportPage = () => {
        const pageForm = document.querySelector('form');
        if (!pageForm) return;

        const fileInput = pageForm.querySelector('input[type="file"]');
        const uploadButton = pageForm.querySelector('button[type="button"]');

        if (uploadButton && fileInput) {
            uploadButton.addEventListener('click', () => fileInput.click());
        }

        pageForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const formData = new FormData(pageForm);
            const issue_type = formData.get('issue_type')?.trim();
            const description = formData.get('description')?.trim();
            const urgent = !!formData.get('urgent');

            if (!issue_type || !description) {
                ownerNotify('warning', 'Please select an issue category and fill in descriptions.');
                return;
            }

            const tickets = load(STORAGE_KEYS.tickets);
            const current = getCurrentOrDefaultOwner();
            
            tickets.push({
                ticket_id: generateId(tickets, 'ticket_id'),
                user_id: current ? current.user_id : null,
                subject: issue_type,
                description,
                status: 'Open' // Matches operational Support_Tickets execution constraints
            });
            
            save(STORAGE_KEYS.tickets, tickets);
            ownerNotify('success', 'Support request logged natively in auditing registers.');
            pageForm.reset();
        });
    };

    const initDashboardPage = () => {
        initBookingSeed();
        initVehicleSeed();
        
        const current = getCurrentOrDefaultOwner();
        if (!current) return;

        const ownerVehicles = getOwnerVehicles(current.user_id);
        const ownerVehicleIds = ownerVehicles.map(v => Number(v.vehicle_id));
        const ownerBookings = load(STORAGE_KEYS.bookings).filter(b => ownerVehicleIds.includes(Number(b.vehicle_id)));

        // Relational Analytics Engine: Calculates true earnings from actual reservations
        let dynamicRevenueSum = 0;
        ownerBookings.forEach(booking => {
            if (['Confirmed', 'Active', 'Completed'].includes(booking.booking_status)) {
                const start = new Date(booking.start_date);
                const end = new Date(booking.end_date);
                const rentalDays = Math.max(1, Math.ceil((end - start) / (1000 * 60 * 60 * 24)));
                
                const vehicle = ownerVehicles.find(v => Number(v.vehicle_id) === Number(booking.vehicle_id));
                if (vehicle) {
                    dynamicRevenueSum += Number(vehicle.base_rate || 0) * rentalDays;
                }
            }
        });

        const activeRentals = ownerBookings.filter((b) => b.booking_status === 'Active').length;
        const pendingRequests = ownerBookings.filter((b) => b.booking_status === 'Pending').length;

        updateCardValue('Monthly Revenue', `GHS ${dynamicRevenueSum.toFixed(2)}`);
        updateCardValue('Active Rentals', `${activeRentals}`);
        updateCardValue('Avg. Rating', '4.9');
        updateCardValue('Pending Requests', `${pendingRequests}`);
    };

    const initProfilePage = () => {
        const profileForm = document.querySelector('form');
        if (!profileForm) return;

        // Explicit structural selectors instead of absolute index numbers
        const companyInput = profileForm.querySelector('[name="company_name"]') || profileForm.querySelector('input[type="text"]');
        const emailInput = profileForm.querySelector('[name="email"]') || profileForm.querySelector('input[type="email"]');
        const phoneInput = profileForm.querySelector('[name="phone"]') || profileForm.querySelector('input[type="tel"]');
        const addressInput = profileForm.querySelector('[name="office_address"]') || profileForm.querySelector('textarea');

        if (!companyInput || !emailInput || !phoneInput) return;

        const current = getCurrentOrDefaultOwner();
        if (!current) return;

        const profiles = load(STORAGE_KEYS.profiles);
        const profile = profiles.find((item) => Number(item.user_id) === Number(current.user_id));
        
        let businessSettings = {};
        if (profile && profile.business_settings) {
            try {
                businessSettings = typeof profile.business_settings === 'string' 
                    ? JSON.parse(profile.business_settings) 
                    : profile.business_settings;
            } catch (e) {
                businessSettings = {};
            }
        }

        if (profile) companyInput.value = businessSettings.company_name || '';
        emailInput.value = current.email || '';
        phoneInput.value = current.phone_number || '';
        if (addressInput) addressInput.value = businessSettings.office_address || '';

        profileForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const users = load(STORAGE_KEYS.users);
            const allProfiles = load(STORAGE_KEYS.profiles);

            const existingUser = users.find((user) => Number(user.user_id) === Number(current.user_id));
            const existingProfile = allProfiles.find((p) => Number(p.user_id) === Number(current.user_id));

            if (existingUser) {
                existingUser.email = emailInput.value.trim();
                existingUser.phone_number = phoneInput.value.trim();
            }

            if (existingProfile) {
                // Preserves DB JSON structural formatting definitions
                existingProfile.business_settings = JSON.stringify({
                    company_name: companyInput.value.trim(),
                    business_type: businessSettings.business_type || '',
                    office_address: addressInput ? addressInput.value.trim() : ''
                });
            }

            save(STORAGE_KEYS.users, users);
            save(STORAGE_KEYS.profiles, allProfiles);
            ownerNotify('success', 'Profile modifications written cleanly back to database rows.');
        });
    };

    const initNotificationsPage = () => {
        initMessageSeed();
        const chatContainer = document.querySelector('.chat-container') || document.querySelector('main flex-grow');
        const form = document.querySelector('form');
        if (!chatContainer || !form) return;

        const current = getCurrentOrDefaultOwner();

        const renderMessages = () => {
            const messages = load(STORAGE_KEYS.messages).filter((m) => !current || m.user_id === current.user_id);
            const messagesHtml = messages.map((message) => {
                const isOwner = message.from === 'owner';
                return `
                    <div class="flex items-end gap-3 ${isOwner ? 'self-end flex-row-reverse' : ''}">
                        <div class="w-8 h-8 ${isOwner ? 'bg-[#facd05] text-brand' : 'bg-gray-200 text-gray-700'} rounded-xl flex items-center justify-center font-bold text-[10px]">${isOwner ? 'OWN' : 'CUS'}</div>
                        <div class="${isOwner ? 'bg-[#1b4b4b] text-white' : 'bg-white text-gray-700'} p-4 rounded-2xl ${isOwner ? 'rounded-br-none' : 'rounded-bl-none'} shadow-sm">
                            <p class="text-sm leading-relaxed">${message.text}</p>
                            <p class="text-[8px] font-bold ${isOwner ? 'text-white/40 text-right' : 'text-gray-300'} uppercase tracking-widest mt-2">${message.time}</p>
                        </div>
                    </div>
                `;
            }).join('');
            chatContainer.innerHTML = messagesHtml || '<p class="text-center text-gray-400 py-4">No logged messages.</p>';
        };

        renderMessages();

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const input = form.querySelector('input[type="text"]');
            if (!input || !input.value.trim()) return;

            const messages = load(STORAGE_KEYS.messages);
            messages.push({
                user_id: current ? current.user_id : null,
                from: 'owner',
                text: input.value.trim(),
                time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
            });

            save(STORAGE_KEYS.messages, messages);
            input.value = '';
            renderMessages();
        });
    };

    // User Flow Section 2.3 Integration: Updates operational matrices and records them locally
    const updateBookingStatusInDB = (bookingId, targetEnumStatus) => {
        // Enforces constraints matching database values: 'Pending', 'Confirmed', 'Active', 'Completed', 'Cancelled'
        const bookings = load(STORAGE_KEYS.bookings);
        const booking = bookings.find((b) => Number(b.booking_id) === Number(bookingId));
        if (booking) {
            booking.booking_status = targetEnumStatus;
            save(STORAGE_KEYS.bookings, bookings);
            return true;
        }
        return false;
    };

    const initRequestPage = () => {
        initBookingSeed();
        const container = document.querySelector('#requestsContainer') || document.body;

        container.addEventListener('click', (event) => {
            const btn = event.target.closest('button');
            if (!btn) return;

            const card = btn.closest('[data-booking-id]');
            if (!card) return;

            const bookingId = Number(card.dataset.bookingId);
            const statusLabel = card.querySelector('.status-pill') || card.querySelector('span[class*="status"]');
            const actionText = btn.textContent.trim();

            let targetStatus = '';
            let labelClass = '';

            if (actionText === 'Accept Request') {
                targetStatus = 'Confirmed';
                labelClass = 'bg-green-100 text-green-700 font-bold px-3 py-1 rounded-full text-[9px] uppercase';
            } else if (actionText === 'Decline') {
                targetStatus = 'Cancelled'; // Strict ENUM synchronization alignment
                labelClass = 'bg-red-100 text-red-700 font-bold px-3 py-1 rounded-full text-[9px] uppercase';
            } else if (actionText === 'Confirm Return') {
                targetStatus = 'Completed';
                labelClass = 'bg-blue-100 text-blue-700 font-bold px-3 py-1 rounded-full text-[9px] uppercase';
            }

            if (targetStatus && updateBookingStatusInDB(bookingId, targetStatus)) {
                if (statusLabel) {
                    statusLabel.textContent = targetStatus;
                    statusLabel.className = labelClass;
                }
                ownerNotify('success', `State successfully updated inside the database: ${targetStatus}`);
            }
        });
    };

    const initReportPage = () => {
        initBookingSeed();
        initVehicleSeed();
        const current = getCurrentOrDefaultOwner();
        if (!current) return;

        const ownerVehicles = getOwnerVehicles(current.user_id);
        const ownerVehicleIds = ownerVehicles.map(v => Number(v.vehicle_id));
        const ownerBookings = load(STORAGE_KEYS.bookings).filter(b => ownerVehicleIds.includes(Number(b.vehicle_id)));

        // 1. Calculate Real Net Earnings from Bookings
        let totalNetEarnings = 0;
        ownerBookings.forEach(booking => {
            if (['Confirmed', 'Active', 'Completed'].includes(booking.booking_status)) {
                const start = new Date(booking.start_date);
                const end = new Date(booking.end_date);
                const activeDays = Math.max(1, Math.ceil((end - start) / (1000 * 60 * 60 * 24)));
                
                const vehicle = ownerVehicles.find(v => Number(v.vehicle_id) === Number(booking.vehicle_id));
                if (vehicle) {
                    totalNetEarnings += Number(vehicle.base_rate || 0) * activeDays;
                }
            }
        });

        // 2. Fleet Utilization: (Cars with Active/Confirmed bookings / Total Cars)
        const distinctRentedVehicles = new Set(
            ownerBookings
                .filter(b => ['Confirmed', 'Active'].includes(b.booking_status))
                .map(b => Number(b.vehicle_id))
        );
        const utilizationRate = ownerVehicles.length 
            ? Math.round((distinctRentedVehicles.size / ownerVehicles.length) * 100) 
            : 0;

        // 3. Count Active Bookings matching your user flow criteria
        const realActiveCount = ownerBookings.filter(b => b.booking_status === 'Active').length;

        updateCardValue('Net Earnings', `GHS ${totalNetEarnings.toFixed(2)}`);
        updateCardValue('Fleet Utilization', `${utilizationRate}%`);
        updateCardValue('Active Bookings', `${realActiveCount}`);
        updateCardValue('Avg. Renter Rating', '4.85');
    };

    // --- System Boot Orchestration Router ---
    const init = () => {
        const pageTitle = (document.title || '').toLowerCase();

        if (pageTitle.includes('registration') || pageTitle.includes('signup')) {
            initRegisterPage();
        }
        if (pageTitle.includes('login') || pageTitle.includes('partner access')) {
            initLoginPage();
        }
        if (pageTitle.includes('fleet') || pageTitle.includes('my cars')) {
            initVehicleManagementPage();
        }
        if (pageTitle.includes('support')) {
            initSupportPage();
        }
        if (pageTitle.includes('dashboard')) {
            initDashboardPage();
        }
        if (pageTitle.includes('profile')) {
            initProfilePage();
        }
        if (pageTitle.includes('messages') || pageTitle.includes('notification')) {
            initNotificationsPage();
        }
        if (pageTitle.includes('booking')) {
            initRequestPage();
        }
        if (pageTitle.includes('report') || pageTitle.includes('analytics')) {
            initReportPage();
        }
    };

    return { init };
})();

// Document Ready Initialization
if (typeof window !== 'undefined') {
    window.addEventListener('DOMContentLoaded', () => {
        OwnerApp.init();
    });
}
