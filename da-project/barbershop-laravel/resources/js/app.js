document.addEventListener('DOMContentLoaded', () => {
    const registrationForm = document.querySelector('[data-customer-register]');
    if (registrationForm) {
        const password = registrationForm.querySelector('[name="password"]');
        const confirmation = registrationForm.querySelector('[name="password_confirmation"]');
        const error = registrationForm.querySelector('#password-confirmation-error');
        const validateConfirmation = () => {
            const mismatch = confirmation.value !== '' && password.value !== confirmation.value;
            const message = mismatch ? 'Ulangi kata sandi harus sama persis dengan kata sandi.' : '';
            confirmation.setCustomValidity(message);
            confirmation.setAttribute('aria-invalid', String(mismatch));
            error.textContent = message;
            return !mismatch;
        };
        password.addEventListener('input', validateConfirmation);
        confirmation.addEventListener('input', validateConfirmation);
        registrationForm.addEventListener('submit', (event) => {
            if (!validateConfirmation()) {
                event.preventDefault();
                confirmation.reportValidity();
            }
        });
    }

    document.querySelectorAll('[data-otp-resend-at]').forEach((button) => {
        const retryAt = Date.parse(button.dataset.otpResendAt || '');
        let timer;
        const update = () => {
            const seconds = Number.isFinite(retryAt) ? Math.max(0, Math.ceil((retryAt - Date.now()) / 1000)) : 0;
            button.disabled = seconds > 0;
            button.textContent = seconds > 0 ? `Kirim ulang dalam ${seconds} detik` : 'Kirim kode / kirim ulang';
            if (seconds === 0 && timer) clearInterval(timer);
        };
        update();
        if (button.disabled) timer = setInterval(update, 1000);
    });

    const money = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    });

    const mobileMenuButton = document.querySelector('#mobile-menu-button');
    const mobileMenu = document.querySelector('#mobile-menu');

    mobileMenuButton?.addEventListener('click', () => {
        const isOpen = !mobileMenu.classList.contains('hidden');
        mobileMenu.classList.toggle('hidden', isOpen);
        mobileMenuButton.setAttribute('aria-expanded', String(!isOpen));
        mobileMenuButton.querySelector('span').textContent = isOpen ? '≡' : '×';
    });

    const customerEntryModal = document.querySelector('#customer-entry-modal');
    const customerEntryChoiceKey = 'homcuts-customer-entry-choice';
    const rememberCustomerEntryChoice = (choice) => {
        try {
            localStorage.setItem(customerEntryChoiceKey, choice);
        } catch (_) {}
    };
    const closeCustomerEntryModal = (choice = 'guest') => {
        if (!customerEntryModal) return;
        const isOpen = !customerEntryModal.classList.contains('hidden')
            || document.documentElement.classList.contains('customer-entry-visible');
        if (!isOpen) return;
        rememberCustomerEntryChoice(choice);
        customerEntryModal.classList.add('hidden');
        customerEntryModal.classList.remove('grid');
        document.documentElement.classList.remove('customer-entry-visible');
        document.body.classList.remove('overflow-hidden');
    };
    const openCustomerEntryModal = () => {
        if (!customerEntryModal) return;
        customerEntryModal.classList.remove('hidden');
        customerEntryModal.classList.add('grid');
        document.documentElement.classList.add('customer-entry-visible');
        document.body.classList.add('overflow-hidden');
        customerEntryModal.querySelector('input[name="email"]')?.focus({ preventScroll: true });
    };

    document.querySelectorAll('[data-open-customer-entry]').forEach((button) => {
        button.addEventListener('click', () => {
            mobileMenu?.classList.add('hidden');
            mobileMenuButton?.setAttribute('aria-expanded', 'false');
            if (mobileMenuButton?.querySelector('span')) mobileMenuButton.querySelector('span').textContent = '≡';
            openCustomerEntryModal();
        });
    });
    document.querySelectorAll('[data-customer-entry-close]').forEach((button) => {
        button.addEventListener('click', () => closeCustomerEntryModal());
    });
    document.querySelector('[data-customer-entry-guest]')?.addEventListener('click', () => closeCustomerEntryModal('guest'));
    document.querySelectorAll('[data-customer-entry-choice]').forEach((link) => {
        link.addEventListener('click', () => rememberCustomerEntryChoice(link.dataset.customerEntryChoice));
    });
    document.querySelector('[data-customer-entry-login-form]')?.addEventListener('submit', () => rememberCustomerEntryChoice('login'));

    if (document.documentElement.classList.contains('customer-entry-visible')) {
        document.body.classList.add('overflow-hidden');
        customerEntryModal?.querySelector('input[name="email"]')?.focus({ preventScroll: true });
    }

    const bookingType = document.querySelector('#booking-type');
    const artistOptions = document.querySelector('#artist-options');
    const bookingTabs = document.querySelectorAll('[data-booking-mode]');

    const setBookingMode = (mode) => {
        if (!bookingType || !artistOptions) return;
        bookingType.value = mode;
        artistOptions.classList.toggle('hidden', mode !== 'artist');
        bookingTabs.forEach((tab) => {
            const active = tab.dataset.bookingMode === mode;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', String(active));
        });
    };

    bookingTabs.forEach((tab) => tab.addEventListener('click', () => setBookingMode(tab.dataset.bookingMode)));
    document.querySelectorAll('[data-book-artist]').forEach((button) => button.addEventListener('click', () => {
        setBookingMode('artist');
        const radio = document.querySelector(`input[name="artist_id"][value="${button.dataset.bookArtist}"]`);
        if (radio) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change', { bubbles: true }));
        }
        document.querySelector('form[action$="/bookings"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }));
    if (bookingType) setBookingMode(bookingType.value);

    const bookingForm = document.querySelector('[data-booking-form]');
    const availabilityBox = document.querySelector('#booking-availability');
    const bookingTime = bookingForm?.querySelector('[name="appointment_time"]');
    const bookingTimeHelp = document.querySelector('#booking-time-help');
    const timePicker = bookingForm?.querySelector('[data-time-picker]');
    const timeTrigger = bookingForm?.querySelector('#booking-time-trigger');
    const timeLabel = bookingForm?.querySelector('[data-time-label]');
    const timePanel = bookingForm?.querySelector('#booking-time-panel');
    const timeHours = bookingForm?.querySelector('[data-time-hours]');
    const timeMinutes = bookingForm?.querySelector('[data-time-minutes]');
    const submitBooking = bookingForm?.querySelector('[type="submit"]');
    const timeTooltip = document.createElement('div');
    timeTooltip.className = 'booking-time-tooltip';
    timeTooltip.setAttribute('role', 'tooltip');
    document.body.append(timeTooltip);
    timeMinutes?.addEventListener('pointerover', (event) => {
        const wrapper = event.target.closest('.booking-time-choice-wrap[data-tooltip]');
        if (!wrapper) return;
        timeTooltip.textContent = wrapper.dataset.tooltip;
        timeTooltip.classList.add('is-visible');
    });
    timeMinutes?.addEventListener('pointermove', (event) => {
        if (!timeTooltip.classList.contains('is-visible')) return;
        const left = Math.min(event.clientX + 12, window.innerWidth - timeTooltip.offsetWidth - 8);
        const top = Math.min(event.clientY + 12, window.innerHeight - timeTooltip.offsetHeight - 8);
        timeTooltip.style.left = `${Math.max(8, left)}px`;
        timeTooltip.style.top = `${Math.max(8, top)}px`;
    });
    timeMinutes?.addEventListener('pointerout', (event) => {
        if (event.target.closest('.booking-time-choice-wrap[data-tooltip]')
            && !event.target.closest('.booking-time-choice-wrap[data-tooltip]')?.contains(event.relatedTarget)) {
            timeTooltip.classList.remove('is-visible');
        }
    });
    let timeAvailabilityRequest;
    let timeSlots = new Map();
    let activeTimeHour = null;
    let preferredBookingTime = bookingTime?.value || '';

    const closeTimePicker = () => {
        timePanel?.classList.add('hidden');
        timeTrigger?.setAttribute('aria-expanded', 'false');
    };

    const setBookingTime = (slot) => {
        if (!slot?.available) return;
        bookingTime.value = slot.time;
        preferredBookingTime = slot.time;
        timeLabel.textContent = slot.time;
        submitBooking.disabled = false;
        availabilityBox.className = 'mt-4 border border-sage bg-sage/15 px-3 py-3 text-xs text-green-800';
        availabilityBox.textContent = `Slot tersedia sampai ${slot.ends_at}. Capster: ${slot.barber}.`;
        availabilityBox.classList.remove('hidden');
        closeTimePicker();
    };

    const renderMinuteOptions = (hour) => {
        activeTimeHour = hour;
        timeHours.querySelectorAll('[data-hour]').forEach((button) => {
            button.classList.toggle('is-active', button.dataset.hour === hour);
        });
        timeMinutes.replaceChildren();

        for (let minute = 0; minute < 60; minute += 1) {
            const time = `${hour}:${String(minute).padStart(2, '0')}`;
            const slot = timeSlots.get(time) || {
                time,
                available: false,
                reason: 'Waktu ini berada di luar jam operasional.',
            };
            const wrapper = document.createElement('span');
            wrapper.className = 'booking-time-choice-wrap';
            if (!slot.available) {
                wrapper.dataset.tooltip = slot.reason;
                wrapper.setAttribute('aria-label', `${time}: ${slot.reason}`);
            }

            const button = document.createElement('button');
            button.className = `booking-time-choice${bookingTime.value === time ? ' is-active' : ''}`;
            button.type = 'button';
            button.textContent = String(minute).padStart(2, '0');
            button.disabled = !slot.available;
            button.setAttribute('aria-label', slot.available ? time : `${time}, tidak tersedia`);
            button.addEventListener('click', () => setBookingTime(slot));
            wrapper.append(button);
            timeMinutes.append(wrapper);
        }
    };

    const renderTimeOptions = (slots, preferredTime = '') => {
        timeSlots = new Map(slots.map((slot) => [slot.time, slot]));
        const availableSlots = slots.filter((slot) => slot.available);

        const selectedSlot = timeSlots.get(preferredTime);
        if (selectedSlot?.available) {
            bookingTime.value = selectedSlot.time;
            timeLabel.textContent = selectedSlot.time;
        } else {
            bookingTime.value = '';
            timeLabel.textContent = 'Pilih waktu yang tersedia';
        }

        const firstHour = slots[0]?.time.slice(0, 2);
        const lastHour = slots.at(-1)?.time.slice(0, 2);
        timeHours.replaceChildren();

        if (firstHour && lastHour) {
            for (let hour = Number(firstHour); hour <= Number(lastHour); hour += 1) {
                const hourText = String(hour).padStart(2, '0');
                const hourSlots = slots.filter((slot) => slot.time.startsWith(`${hourText}:`));
                const hourAvailable = hourSlots.some((slot) => slot.available);
                const hourButton = document.createElement('button');
                hourButton.className = `booking-time-choice${activeTimeHour === hourText ? ' is-active' : ''}`;
                hourButton.type = 'button';
                hourButton.textContent = hourText;
                hourButton.classList.toggle('is-unavailable', !hourAvailable);
                hourButton.dataset.hour = hourText;
                if (!hourAvailable) {
                    hourButton.title = [...new Set(hourSlots.map((slot) => slot.reason).filter(Boolean))].join(' ');
                }
                hourButton.addEventListener('click', () => renderMinuteOptions(hourText));
                timeHours.append(hourButton);
            }
        }

        if (slots.length) {
            const selectedHour = bookingTime.value ? bookingTime.value.slice(0, 2) : null;
            const preferredHour = selectedHour || activeTimeHour;
            activeTimeHour = preferredHour && slots.some((slot) => slot.time.startsWith(`${preferredHour}:`))
                ? preferredHour
                : firstHour;
            renderMinuteOptions(activeTimeHour);
            timeTrigger.disabled = false;
            availabilityBox.classList.add('hidden');
            submitBooking.disabled = !bookingTime.value;
        } else {
            timeMinutes.replaceChildren();
            timeTrigger.disabled = true;
            timeLabel.textContent = 'Tidak ada waktu yang tersedia';
            availabilityBox.className = 'mt-4 border border-orange/40 bg-orange/10 px-3 py-3 text-xs text-orange';
            availabilityBox.textContent = 'Tidak ada pilihan waktu pada tanggal dan pilihan capster ini.';
            availabilityBox.classList.remove('hidden');
            submitBooking.disabled = true;
        }
    };

    const loadBookingTimeOptions = async () => {
        if (!bookingForm || !bookingTime || !availabilityBox) return;
        timeAvailabilityRequest?.abort();
        bookingTime.value = '';
        timeLabel.textContent = 'Memeriksa waktu…';
        timeTrigger.disabled = true;
        submitBooking.disabled = true;
        closeTimePicker();

        const service = bookingForm.querySelector('[name="service_id"]')?.value;
        const date = bookingForm.querySelector('[name="appointment_date"]')?.value;
        const mode = bookingForm.querySelector('[name="booking_type"]')?.value;
        const artist = bookingForm.querySelector('[name="artist_id"]:checked')?.value;
        if (!service || !date || (mode === 'artist' && !artist)) {
            timeLabel.textContent = 'Pilih tanggal dan layanan terlebih dahulu';
            return;
        }

        timeAvailabilityRequest = new AbortController();
        availabilityBox.className = 'mt-4 border border-ink/20 bg-cream px-3 py-3 text-xs text-muted';
        availabilityBox.textContent = 'Memeriksa jadwal layanan, capster, dan booking…';
        availabilityBox.classList.remove('hidden');

        const params = new URLSearchParams({
            booking_type: mode,
            service_id: service,
            appointment_date: date,
        });
        if (mode === 'artist') params.set('artist_id', artist);

        try {
            const response = await fetch(`${bookingForm.dataset.minuteAvailabilityUrl}?${params}`, {
                headers: { Accept: 'application/json' },
                signal: timeAvailabilityRequest.signal,
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Ketersediaan waktu gagal dimuat.');
            }

            renderTimeOptions(Array.isArray(result.slots) ? result.slots : [], preferredBookingTime);
            preferredBookingTime = bookingTime.value;
        } catch (error) {
            if (error.name === 'AbortError') return;
            timeLabel.textContent = 'Waktu tidak dapat dimuat';
            timeTrigger.disabled = true;
            submitBooking.disabled = true;
            availabilityBox.className = 'mt-4 border border-red-300 bg-red-50 px-3 py-3 text-xs text-red-800';
            availabilityBox.textContent = `${error.message} Coba ubah pilihan atau muat ulang halaman.`;
        }
    };

    timeTrigger?.addEventListener('click', () => {
        const open = timePanel.classList.contains('hidden');
        timePanel.classList.toggle('hidden', !open);
        timeTrigger.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('click', (event) => {
        if (timePicker && !timePicker.contains(event.target)) closeTimePicker();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeTimePicker();
    });
    bookingForm?.querySelectorAll('[name="service_id"], [name="appointment_date"], [name="artist_id"]').forEach((input) => {
        input.addEventListener('change', loadBookingTimeOptions);
    });
    bookingTabs.forEach((tab) => tab.addEventListener('click', loadBookingTimeOptions));
    if (bookingTimeHelp) {
        bookingTimeHelp.textContent = `Estimasi layanan ${bookingForm.dataset.serviceDuration || 45} menit. Waktu abu-abu tidak dapat dipilih; arahkan kursor untuk mengetahui alasannya.`;
    }
    if (bookingForm) loadBookingTimeOptions();

    const filterButtons = document.querySelectorAll('[data-filter]');
    const productCards = document.querySelectorAll('.product-card');
    const productCount = document.querySelector('#product-count');

    filterButtons.forEach((button) => button.addEventListener('click', () => {
        const filter = button.dataset.filter;
        let visible = 0;
        filterButtons.forEach((item) => item.classList.toggle('is-active', item === button));
        productCards.forEach((card) => {
            const show = filter === 'Semua produk' || card.dataset.category === filter;
            card.classList.toggle('hidden', !show);
            if (show) visible += 1;
        });
        if (productCount) productCount.textContent = `${visible} PRODUK`;
    }));

    const successModal = document.querySelector('#success-modal');
    const cartStorageKey = 'homcuts-cart';
    const legacyCartStorageKey = 'brass-blade-cart';
    const cartProductCatalog = JSON.parse(document.querySelector('#cart-product-catalog')?.textContent || '[]');
    const cartProductById = new Map(cartProductCatalog.map((product) => [Number(product.id), product]));
    let storedCart = [];
    try {
        storedCart = JSON.parse(localStorage.getItem(cartStorageKey) || localStorage.getItem(legacyCartStorageKey) || '[]');
        storedCart = Array.isArray(storedCart) ? storedCart.map((item) => {
            const product = cartProductById.get(Number(item.id));
            if (!product) return null;

            return {
                ...product,
                quantity: Math.min(10, Number(product.stock), Math.max(1, Number(item.quantity) || 1)),
            };
        }).filter(Boolean) : [];
        localStorage.removeItem(legacyCartStorageKey);
    } catch {
        localStorage.removeItem(cartStorageKey);
        localStorage.removeItem(legacyCartStorageKey);
    }

    let cart = successModal?.dataset.clearCart === 'true' ? [] : storedCart;
    const drawer = document.querySelector('#cart-drawer');
    const backdrop = document.querySelector('#cart-backdrop');
    const cartItems = document.querySelector('#cart-items');
    const cartSummary = document.querySelector('#cart-summary');
    const cartTotal = document.querySelector('#cart-total');
    const cartCount = document.querySelector('#cart-count');
    const drawerCount = document.querySelector('#drawer-count');
    const checkoutModal = document.querySelector('#checkout-modal');
    const cartJson = document.querySelector('#cart-json');
    const cartToast = document.querySelector('#cart-toast');
    let toastTimer;

    const escapeHtml = (value) => String(value).replace(/[&<>'"]/g, (character) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;',
    })[character]);
    const saveCart = () => localStorage.setItem(cartStorageKey, JSON.stringify(cart));

    const renderCart = () => {
        const count = cart.reduce((sum, item) => sum + item.quantity, 0);
        const total = cart.reduce((sum, item) => sum + item.price * item.quantity, 0);
        cartCount.textContent = String(count).padStart(2, '0');
        drawerCount.textContent = count;
        cartTotal.textContent = money.format(total);
        cartSummary.classList.toggle('hidden', cart.length === 0);

        if (cart.length === 0) {
            cartItems.innerHTML = '<div class="grid h-full place-content-center text-center"><span class="font-display text-5xl text-sage">∅</span><h3 class="mt-5 font-display text-3xl">Keranjang masih kosong.</h3><p class="mt-2 text-xs text-muted">Temukan produk pilihan capster kami.</p><a class="link-button mx-auto mt-6" href="/shop">Lihat toko produk →</a></div>';
        } else {
            cartItems.innerHTML = cart.map((item) => `
                <div class="grid grid-cols-[88px_1fr] gap-4 border-b border-ink/15 py-5">
                    <div class="min-h-28 border border-ink/10 bg-cover bg-center" style="background-image:url('${escapeHtml(item.image_url || '/og.png')}');background-position:${escapeHtml(item.image_position || '50% 50%')};background-size:${escapeHtml(item.image_size || 'cover')}"></div>
                    <div class="grid grid-cols-[1fr_auto] items-center">
                        <span class="text-[8px] uppercase tracking-[.1em] text-muted">${escapeHtml(item.category)}</span>
                        <h3 class="col-span-2 font-display text-xl">${escapeHtml(item.name)}</h3>
                        <div><b class="text-[10px]">${money.format(item.price)}</b><small class="mt-1 block text-[8px] text-muted">Stok tersedia: ${Number(item.stock)}</small></div>
                        <div class="grid grid-cols-3 items-center border border-ink text-center">
                            <button class="h-8 px-3" type="button" data-cart-change="-1" data-product-id="${Number(item.id)}">−</button>
                            <span class="text-[9px]">${Number(item.quantity)}</span>
                            <button class="h-8 px-3 disabled:cursor-not-allowed disabled:opacity-30" type="button" data-cart-change="1" data-product-id="${Number(item.id)}" ${Number(item.quantity) >= Number(item.stock) ? 'disabled' : ''}>+</button>
                        </div>
                    </div>
                </div>
            `).join('');
        }

        cartJson.value = JSON.stringify(cart.map(({ id, quantity }) => ({ id, quantity })));
        saveCart();
    };

    const openCart = () => {
        drawer.classList.remove('translate-x-full');
        backdrop.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    };

    const closeCart = () => {
        drawer.classList.add('translate-x-full');
        backdrop.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    };

    const showCartToast = (message) => {
        cartToast.textContent = message;
        cartToast.classList.remove('hidden');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => cartToast.classList.add('hidden'), 1800);
    };

    document.querySelectorAll('.add-product').forEach((button) => button.addEventListener('click', () => {
        const product = JSON.parse(button.dataset.product);
        const existing = cart.find((item) => item.id === product.id);
        if (Number(product.stock) < 1 || (existing && existing.quantity >= Number(product.stock))) {
            showCartToast(`Stok ${product.name} hanya tersisa ${Number(product.stock)}.`);
            return;
        }
        if (existing) existing.quantity = Math.min(10, Number(product.stock), existing.quantity + 1);
        else cart.push({ ...product, quantity: 1 });
        renderCart();
        if (button.dataset.openCart === 'true') openCart();
        else showCartToast(`${product.name} ditambahkan ke keranjang`);
    }));

    cartItems.addEventListener('click', (event) => {
        const button = event.target.closest('[data-cart-change]');
        if (!button) return;
        const product = cart.find((item) => item.id === Number(button.dataset.productId));
        if (!product) return;
        if (Number(button.dataset.cartChange) > 0 && product.quantity >= Number(product.stock)) {
            showCartToast(`Stok ${product.name} hanya tersisa ${Number(product.stock)}.`);
            return;
        }
        product.quantity = Math.min(10, Number(product.stock) || 10, product.quantity + Number(button.dataset.cartChange));
        cart = cart.filter((item) => item.quantity > 0);
        renderCart();
    });

    document.querySelector('#open-cart').addEventListener('click', openCart);
    document.querySelector('#close-cart').addEventListener('click', closeCart);
    backdrop.addEventListener('click', closeCart);
    document.querySelector('#open-checkout').addEventListener('click', () => {
        if (!cart.length) return;
        const insufficient = cart.find((item) => item.quantity > Number(cartProductById.get(Number(item.id))?.stock || 0));
        if (insufficient) {
            const remaining = Number(cartProductById.get(Number(insufficient.id))?.stock || 0);
            showCartToast(`Stok ${insufficient.name} hanya tersisa ${remaining}. Kurangi jumlah sebelum checkout.`);
            return;
        }
        closeCart();
        cartJson.value = JSON.stringify(cart.map(({ id, quantity }) => ({ id, quantity })));
        checkoutModal.classList.remove('hidden');
        checkoutModal.classList.add('grid');
        document.body.classList.add('overflow-hidden');
        document.querySelector('#order-name')?.focus();
    });

    const closeCheckout = () => {
        checkoutModal.classList.add('hidden');
        checkoutModal.classList.remove('grid');
        document.body.classList.remove('overflow-hidden');
    };
    document.querySelector('#close-checkout').addEventListener('click', closeCheckout);
    checkoutModal.addEventListener('click', (event) => {
        if (event.target === checkoutModal) closeCheckout();
    });

    if (successModal) {
        const closeSuccess = () => successModal.remove();
        document.querySelector('#close-success').addEventListener('click', closeSuccess);
        document.querySelector('#success-action').addEventListener('click', closeSuccess);
        successModal.addEventListener('click', (event) => {
            if (event.target === successModal) closeSuccess();
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        closeCustomerEntryModal();
        closeCart();
        closeCheckout();
        successModal?.remove();
    });

    renderCart();

    const paymentScreen = document.querySelector('#payment-screen');

    if (paymentScreen) {
        if (paymentScreen.dataset.clearProductCart === 'true') {
            localStorage.removeItem(cartStorageKey);
            localStorage.removeItem(legacyCartStorageKey);
            cart = [];
            renderCart();
        }

        const countdown = document.querySelector('#payment-countdown');
        const expiresAt = paymentScreen.dataset.expiresAt ? new Date(paymentScreen.dataset.expiresAt) : null;
        const pendingPanel = document.querySelector('#payment-pending');
        const finishedPanel = document.querySelector('#payment-finished');
        const title = document.querySelector('#payment-title');
        const badge = document.querySelector('#payment-status-badge');
        const resultIcon = document.querySelector('#payment-result-icon');
        const resultMessage = document.querySelector('#payment-result-message');
        const bookingSchedule = document.querySelector('#booking-schedule');
        const bookingBarber = document.querySelector('#booking-barber');
        const bookingService = document.querySelector('#booking-service');
        const bookingQueue = document.querySelector('#booking-queue');
        const bookingScheduleNotice = document.querySelector('#booking-schedule-notice');
        let statusRequestRunning = false;
        let statusTimer;

        const shouldRefreshStatus = () => paymentScreen.dataset.currentStatus === 'pending'
            || (paymentScreen.dataset.isBooking === 'true'
                && !['completed', 'cancelled'].includes(paymentScreen.dataset.bookingStatus));

        const applyBookingInformation = (booking) => {
            if (!booking) return;

            const previousChange = paymentScreen.dataset.scheduleChangedAt || '';
            paymentScreen.dataset.bookingStatus = booking.status || '';
            paymentScreen.dataset.scheduleChangedAt = booking.schedule_changed_at || '';

            if (bookingSchedule) bookingSchedule.textContent = `${booking.schedule || 'Jadwal belum tersedia'}${booking.end_time ? `–${booking.end_time}` : ''}`;
            if (bookingBarber) bookingBarber.textContent = booking.barber || 'Belum ditentukan';
            if (bookingService) bookingService.textContent = booking.service || 'Layanan';
            if (bookingQueue) bookingQueue.textContent = booking.queue_code || '—';

            if (bookingScheduleNotice && booking.schedule_changed_at && booking.schedule_changed_at !== previousChange) {
                bookingScheduleNotice.classList.remove('hidden');
            }
        };

        const applyPaymentStatus = (result) => {
            applyBookingInformation(result.booking);
            paymentScreen.dataset.currentStatus = result.status;
            const label = result.workflow_label || result.status;
            title.textContent = label;
            badge.textContent = label;
            const fullyPaid = result.payment_status === 'paid';
            const depositPaid = result.payment_status === 'partial';
            const bookingCancelled = paymentScreen.dataset.isBooking === 'true'
                && result.booking?.status === 'cancelled';
            const paymentFinished = result.status !== 'pending';
            badge.classList.toggle('border-green-600/40', fullyPaid);
            badge.classList.toggle('bg-green-50', fullyPaid);
            badge.classList.toggle('text-green-700', fullyPaid);
            badge.classList.toggle('border-orange/40', !fullyPaid);
            badge.classList.toggle('bg-orange/10', !fullyPaid);
            badge.classList.toggle('text-orange', !fullyPaid);
            pendingPanel.classList.toggle('hidden', result.status !== 'pending');
            finishedPanel.classList.toggle('hidden', result.status === 'pending');
            resultIcon.textContent = paymentFinished ? '✓' : '!';
            resultIcon.classList.toggle('bg-sage', fullyPaid);
            resultIcon.classList.toggle('bg-orange/15', !fullyPaid);
            resultIcon.classList.toggle('text-orange', !fullyPaid);

            if (bookingCancelled) {
                resultMessage.textContent = 'Booking telah dibatalkan. Mohon hubungi admin untuk informasi lebih lanjut.';
            } else if (depositPaid && paymentScreen.dataset.isBooking === 'true') {
                resultMessage.textContent = `DP 50% sudah diterima. Jadwal Anda telah dikunci. Sisa pembayaran ${money.format(result.remaining_amount || 0)} dibayar di kasir sebelum layanan diselesaikan.`;
            } else if (fullyPaid && paymentScreen.dataset.isBooking === 'true') {
                resultMessage.textContent = 'Pembayaran sudah dikonfirmasi kasir. Booking Anda aktif dan jadwal telah diamankan.';
            } else if (fullyPaid && paymentScreen.dataset.isProductOrder === 'true') {
                resultMessage.textContent = 'Pembayaran sudah dikonfirmasi kasir. Pesanan siap diproses dan diambil di barbershop.';
            } else if (fullyPaid) {
                resultMessage.textContent = 'Pembayaran tunai telah dikonfirmasi dan tercatat pada transaksi.';
            } else if (result.status !== 'pending') {
                resultMessage.textContent = 'Transaksi tidak lagi aktif. Silakan buat pesanan baru atau hubungi admin.';
            }
        };

        const scheduleStatusCheck = (delay = 5000) => {
            clearTimeout(statusTimer);
            if (shouldRefreshStatus()) {
                statusTimer = setTimeout(refreshPaymentStatus, delay);
            }
        };

        const refreshPaymentStatus = async () => {
            if (statusRequestRunning || !shouldRefreshStatus()) return;
            if (document.hidden) {
                scheduleStatusCheck(5000);
                return;
            }

            statusRequestRunning = true;
            let nextDelay = 5000;
            try {
                const response = await fetch(paymentScreen.dataset.statusUrl, { headers: { Accept: 'application/json' } });
                if (response.status === 429) {
                    nextDelay = 30000;
                } else if (response.ok) {
                    applyPaymentStatus(await response.json());
                }
            } catch (_) {
                nextDelay = 10000;
            } finally {
                statusRequestRunning = false;
                scheduleStatusCheck(nextDelay);
            }
        };

        const updateCountdown = () => {
            if (!countdown || !expiresAt) return;
            const remaining = Math.max(0, Math.floor((expiresAt.getTime() - Date.now()) / 1000));
            const minutes = Math.floor(remaining / 60);
            const seconds = remaining % 60;
            countdown.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
        };

        updateCountdown();
        setInterval(updateCountdown, 1000);
        scheduleStatusCheck(1500);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) refreshPaymentStatus();
        });
    }
});
