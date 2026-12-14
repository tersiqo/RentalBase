describe('E2E VERIFICATION — 8 BUG REPORT FIXES (PIC: ZASKIA MAULIDINA)', () => {
  const subdomain = 'babyrental';
  const customerEmail = 'rizky@gmail.com';
  const customerPassword = 'password123';
  const adminEmail = 'budi@babyrental.com';
  const adminPassword = '12345678';

  beforeEach(() => {
    cy.viewport(1280, 800);
  });

  it('BUG-05-002: Tab kategori mereset input pencarian & tombol clear search berfungsi', () => {
    cy.loginCustomer(customerEmail, customerPassword);
    cy.visit(`/client/${subdomain}`);

    cy.get('#q').should('be.visible').clear().type('Car Seat');
    cy.get('button[aria-label="Hapus pencarian"]', { timeout: 15000 }).should('be.visible');

    // Klik tab kategori Stroller pada sidebar katalog
    cy.get('aside').contains('button', 'Stroller').click({ force: true });

    // Input pencarian otomatis kosong dan produk kategori Stroller tampil
    cy.get('#q', { timeout: 15000 }).should('have.value', '');
    cy.contains(/Stroller/i, { timeout: 15000 }).should('be.visible');
  });

  it('BUG-06-004: Keranjang belanja tetap tersimpan di database setelah logout dan login ulang', () => {
    cy.clearCookies();
    cy.clearLocalStorage();

    // Login langsung tanpa cy.session agar bisa uji logout -> login ulang secara nyata
    const doLogin = () => {
      cy.visit('/login');
      cy.contains('button', 'Customer').click({ force: true });
      cy.get('#email').clear().type(customerEmail);
      cy.get('#password').clear().type(`${customerPassword}{enter}`);
      cy.get('body').then(($body) => {
        if ($body.text().includes('Akses Masuk Ditolak')) {
          cy.get('#password').clear().type('12345678{enter}');
        }
      });
      cy.url({ timeout: 30000 }).should('not.include', '/login');
    };

    doLogin();

    // Tambahkan produk via direct checkout endpoint (yang menambahkan item ke keranjang via CartService)
    cy.visit(`/client/${subdomain}/checkout/1`);
    cy.url({ timeout: 20000 }).should('include', `/client/${subdomain}/checkout`);

    // Pastikan item muncul di halaman keranjang
    cy.visit(`/client/${subdomain}/cart`);
    cy.contains('Keranjang Sewa').should('be.visible');
    cy.get('input[type="checkbox"][wire\\:model\\.live="selectedItems"]', { timeout: 15000 })
      .should('have.length.at.least', 1);

    // Lakukan logout penuh via /logout (sesi PHP di-invalidate)
    cy.visit('/logout');
    cy.url({ timeout: 20000 }).should('include', '/login');

    // Login kembali dengan akun yang sama
    doLogin();

    // Buka halaman keranjang lagi -> item harus tetap ada dari database!
    cy.visit(`/client/${subdomain}/cart`);
    cy.get('input[type="checkbox"][wire\\:model\\.live="selectedItems"]', { timeout: 15000 })
      .should('have.length.at.least', 1);
  });

  it('BUG-07-002: Pilihan jam sewa checkout dibatasi pada jam operasional toko (08:00 - 21:00 WIB)', () => {
    cy.loginCustomer(customerEmail, customerPassword);
    cy.visit(`/client/${subdomain}/checkout/6`, {
      onBeforeLoad(win) {
        win.sessionStorage.clear();
      },
    });

    cy.contains('Jam operasional toko:').should('be.visible');
    cy.contains('strong', '08:00 - 21:00 WIB').should('be.visible');

    // Set tanggal mulai ke besok agar semua jam operasional (08..21) aktif meski tes dijalankan malam hari
    const tomorrow = new Date(Date.now() + 86400000).toISOString().split('T')[0];
    const dayAfter = new Date(Date.now() + 3 * 86400000).toISOString().split('T')[0];
    cy.get('#start_date').should('be.visible').clear().type(tomorrow);
    cy.get('#end_date').should('be.visible').clear().type(dayAfter);

    // Pastikan dropdown jam hanya memuat jam 08 sampai 21 (tidak ada 00..07 atau 22..23)
    cy.get('select[aria-label="Jam mulai sewa (24 jam)"] option').then(($options) => {
      const values = [...$options].map((o) => o.value);
      expect(values).to.include('08');
      expect(values).to.include('21');
      expect(values).to.not.include('00');
      expect(values).to.not.include('07');
      expect(values).to.not.include('22');
      expect(values).to.not.include('23');
    });

    // Jika memilih jam 21, menit > 00 harus disabled (hanya 21:00 yang diizinkan)
    cy.get('select[aria-label="Jam mulai sewa (24 jam)"]').select('21');
    cy.get('select[aria-label="Menit mulai sewa"] option[value="30"]').should('be.disabled');
  });

  it('BUG-07-005: Input Nomor KTP / NIK hanya menerima tepat 16 digit angka', () => {
    cy.loginCustomer(customerEmail, customerPassword);
    cy.visit(`/client/${subdomain}/checkout/6`, {
      onBeforeLoad(win) {
        win.sessionStorage.clear();
      },
    });

    // Pastikan tanggal mulai besok agar jam 09:00 selalu valid saat malam hari
    const tomorrow = new Date(Date.now() + 86400000).toISOString().split('T')[0];
    const dayAfter = new Date(Date.now() + 3 * 86400000).toISOString().split('T')[0];
    cy.get('#start_date').should('be.visible').clear().type(tomorrow);
    cy.get('#end_date').should('be.visible').clear().type(dayAfter);
    cy.get('select[aria-label="Jam mulai sewa (24 jam)"]').select('09');

    // Langkah 1 -> 2
    cy.contains('button', 'Lanjut ke Pengiriman').should('not.be.disabled').click();
    cy.contains('h2', 'Pengiriman & Kontak').should('be.visible');
    cy.get('#addressText').should('be.visible').clear().type('Jl. Soekarno Hatta No. 123 Lowokwaru Malang');
    cy.get('#wa').should('be.visible').clear().type('081234567890');

    // Langkah 2 -> 3
    cy.contains('button', 'Lanjut ke Jaminan Identitas').click();
    cy.contains('h2', 'Identitas & Jaminan Penyewa').should('be.visible');

    // Jika mode KTP tersimpan aktif, klik tombol "Ganti KTP" agar form manual terbuka
    cy.get('body').then(($body) => {
      const gantiBtn = $body.find('button:contains("Ganti KTP")');
      if (gantiBtn.length > 0 && gantiBtn.is(':visible')) {
        cy.contains('button', 'Ganti KTP').click();
      }
    });

    // Ketik huruf + angka pendek -> huruf otomatis tersaring
    cy.get('#identity_number').should('be.visible').clear().type('KTPASAL123');
    cy.get('#identity_number').should('have.value', '123');
    cy.contains('3/16 digit').should('be.visible');
    cy.contains('Nomor KTP / NIK harus terdiri dari tepat 16 digit angka.').should('be.visible');

    // Coba lanjut ke Step 4 dengan NIK kurang dari 16 digit -> harus dicegat
    cy.contains('button', 'Lanjut ke Konfirmasi').click();
    cy.contains('Nomor KTP / NIK wajib terdiri dari tepat 16 digit angka.').should('be.visible');

    // Ketik 16 digit angka valid -> counter berubah ke 16/16 digit
    cy.get('#identity_number').clear().type('3573010101900099');
    cy.get('#identity_number').should('have.value', '3573010101900099');
    cy.contains('16/16 digit').should('be.visible');
  });

  it('BUG-07-004: Data inputan dan foto KTP/Swafoto tetap tersimpan setelah reload halaman (F5)', () => {
    cy.loginCustomer(customerEmail, customerPassword);
    cy.intercept('POST', `**/client/${subdomain}/checkout/temp-identity`).as('uploadTempIdentity');
    cy.intercept('DELETE', `**/client/${subdomain}/checkout/temp-identity/*`).as('removeTempIdentity');

    cy.visit(`/client/${subdomain}/checkout/6`, {
      onBeforeLoad(win) {
        win.sessionStorage.clear();
      },
    });

    const tomorrow = new Date(Date.now() + 86400000).toISOString().split('T')[0];
    const dayAfter = new Date(Date.now() + 3 * 86400000).toISOString().split('T')[0];
    cy.get('#start_date').should('be.visible').clear().type(tomorrow);
    cy.get('#end_date').should('be.visible').clear().type(dayAfter);
    cy.get('select[aria-label="Jam mulai sewa (24 jam)"]').select('10');

    cy.contains('button', 'Lanjut ke Pengiriman').should('not.be.disabled').click();
    cy.contains('h2', 'Pengiriman & Kontak').should('be.visible');
    cy.get('#addressText').should('be.visible').clear().type('Jl. Veteran No. 45 Klojen Kota Malang');
    cy.get('#wa').should('be.visible').clear().type('081234567890');

    cy.contains('button', 'Lanjut ke Jaminan Identitas').click();
    cy.contains('h2', 'Identitas & Jaminan Penyewa').should('be.visible');

    cy.get('body').then(($body) => {
      const gantiBtn = $body.find('button:contains("Ganti KTP")');
      if (gantiBtn.length > 0 && gantiBtn.is(':visible')) {
        cy.contains('button', 'Ganti KTP').click();
      }
    });

    cy.get('#identity_number').should('be.visible').clear().type('3573010101900088');

    // Unggah KTP & Swafoto -> tunggu tersimpan sementara di server
    cy.get('#identity_document_image').selectFile('cypress/fixtures/sample-ktp.jpg', { force: true });
    cy.wait('@uploadTempIdentity').its('response.statusCode').should('eq', 200);

    cy.get('#face_image').selectFile('cypress/fixtures/sample-ktp.jpg', { force: true });
    cy.wait('@uploadTempIdentity').its('response.statusCode').should('eq', 200);

    cy.contains('label', 'Ganti KTP').should('be.visible');
    cy.contains('label', 'Ganti Swafoto').should('be.visible');

    // Simulasi refresh halaman (F5)
    cy.reload();

    // Setelah reload: draf tetap di Step 3, NIK terjaga, dan preview KTP & Swafoto tetap muncul!
    cy.contains('Draf formulir Anda dipulihkan otomatis').should('be.visible');
    cy.get('#identity_number').should('be.visible').and('have.value', '3573010101900088');
    cy.contains('label', 'Ganti KTP').should('be.visible');
    cy.contains('label', 'Ganti Swafoto').should('be.visible');

    // Bersihkan kedua file sementara setelah pengujian
    cy.get('button:contains("Hapus"):visible').first().click();
    cy.wait('@removeTempIdentity').its('response.statusCode').should('eq', 200);
    cy.get('button:contains("Hapus"):visible').first().click();
    cy.wait('@removeTempIdentity').its('response.statusCode').should('eq', 200);
  });

  it('BUG-08-003 & BUG-09-008: Preview gambar bukti transfer dan tombol tutup pada toast/notifikasi', () => {
    cy.loginCustomer(customerEmail, customerPassword);
    cy.visit(`/my-orders?client=${subdomain}`);

    // Cari link detail pesanan apa pun, prioritas yang berstatus Menunggu Pembayaran
    cy.get('body').then(($body) => {
      const waitingLinks = $body.find('a[href*="/my-orders/"]').filter((_, el) => {
        const cardText = el.closest('div')?.parentElement?.innerText || '';
        return cardText.includes('Menunggu Pembayaran') || cardText.includes('Bayar');
      });

      const targetHref = waitingLinks.length > 0
        ? waitingLinks.first().attr('href')
        : $body.find('a[href*="/my-orders/"]').first().attr('href');

      expect(targetHref, 'Harus ada minimal 1 pesanan di /my-orders').to.be.a('string');
      cy.visit(targetHref);
    });

    // Uji BUG-09-008: Klik tombol Salin (nomor rekening / kode order) -> toast tampil & bisa ditutup manual via [X]
    cy.get('body').then(($body) => {
      if ($body.find('button:contains("Salin"):visible').length > 0) {
        cy.contains('button', 'Salin').first().click({ force: true });
        cy.get('button[aria-label="Tutup toast"]', { timeout: 5000 }).should('be.visible').click({ force: true });
        cy.get('button[aria-label="Tutup toast"]').should('not.be.visible');
      }
    });

    // Uji BUG-08-003: Jika form upload bukti transfer tersedia di order ini, cek preview gambar + tombol Ganti & Hapus
    cy.get('body').then(($body) => {
      if ($body.find('input[name="payment_proof"]').length > 0) {
        cy.get('input[name="payment_proof"]').selectFile('cypress/fixtures/sample-ktp.jpg', { force: true });
        cy.get('img[alt="Preview Bukti Transfer"]', { timeout: 10000 }).should('be.visible');
        cy.contains('sample-ktp.jpg').should('be.visible');
        cy.contains('label', 'Ganti').should('be.visible');
        cy.contains('button', 'Hapus').should('be.visible').click({ force: true });
        cy.contains('label', 'Pilih File Bukti Transfer').should('be.visible');
      }
    });
  });

  it('BUG-10-004: Admin damage-cases endpoint unit sesuai pesanan & menolak unit yang tidak cocok', () => {
    cy.loginAdmin(adminEmail, adminPassword);
    cy.visit('/admin/damage-cases/create');
    cy.contains('Buat Tiket Kasus Kerusakan').should('be.visible');

    // Ambil 1 order ID dan 1 unit ID yang tidak cocok dengan order tersebut dari halaman create
    cy.get('select[name="order_id"] option').then(($orderOpts) => {
      const firstOrderId = [...$orderOpts].map((o) => o.value).find((v) => v && v !== '');
      expect(firstOrderId).to.be.a('string');

      // Cek API getUnits untuk order tersebut
      cy.request(`/admin/damage-cases/units?order_id=${firstOrderId}`).then((res) => {
        expect(res.status).to.eq(200);
        expect(res.body).to.be.an('array');
        const validIds = res.body.map((u) => String(u.id));

        // Cek apakah ada unit lain di halaman yang bukan milik order tersebut
        cy.get('select[name="equipment_unit_id"] option').then(($unitOpts) => {
          const allUnitIds = [...$unitOpts].map((o) => o.value).filter((v) => v && v !== '');
          const mismatchedUnitId = allUnitIds.find((id) => !validIds.includes(id));

          if (mismatchedUnitId) {
            cy.get('meta[name="csrf-token"]').invoke('attr', 'content').then((csrfToken) => {
              cy.request({
                method: 'POST',
                url: '/admin/damage-cases',
                form: true,
                followRedirect: false,
                failOnStatusCode: false,
                headers: { 'X-CSRF-TOKEN': csrfToken },
                body: {
                  _token: csrfToken,
                  order_id: firstOrderId,
                  equipment_unit_id: mismatchedUnitId,
                  description: 'Pengujian validasi unit tidak sesuai pesanan (E2E BUG-10-004)',
                  repair_cost: 50000,
                  fine_amount: 0,
                },
              }).then((postRes) => {
                // Harus ditolak (redirect back ke form create / 302 bukan redirect ke /admin/damage-cases/{id})
                expect(postRes.status).to.eq(302);
                expect(postRes.headers.location).to.not.match(/\/admin\/damage-cases\/\d+$/);
              });
            });
          }
        });
      });
    });
  });
});
