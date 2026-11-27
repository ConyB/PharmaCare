/* Centralized browser-memory data foundation for future UI modules. */
const mockRoles = [
  { id: 1, name: 'Administrator', code: 'ADMIN', description: 'Organization-wide pharmacy administration.', isActive: true },
  { id: 2, name: 'Pharmacist', code: 'PHARMACIST', description: 'Assigned-branch pharmacy operations.', isActive: true },
  { id: 3, name: 'Cashier', code: 'CASHIER', description: 'Assigned-branch sales operations.', isActive: true }
];

const mockUsers = [
  { id: 1, roleId: 1, name: 'Demo Administrator', initials: 'DA', email: 'admin@demo.local', phone: '+256 700 214 800', username: 'demoadmin', password: 'DemoPass123!', profileImage: null, status: 'Active', branchId: null, lastLoginAt: null, createdAt: '2026-01-01T08:00:00.000Z', updatedAt: '2026-01-01T08:00:00.000Z' },
  { id: 2, roleId: 2, name: 'Demo Pharmacist', initials: 'DP', email: 'pharmacist@demo.local', phone: '+256 700 214 801', username: 'demopharmacist', password: 'DemoPass123!', profileImage: null, status: 'Active', branchId: 1, lastLoginAt: null, createdAt: '2026-01-02T08:00:00.000Z', updatedAt: '2026-01-02T08:00:00.000Z' },
  { id: 3, roleId: 3, name: 'Demo Cashier', initials: 'DC', email: 'cashier@demo.local', phone: '+256 700 214 802', username: 'democashier', password: 'DemoPass123!', profileImage: null, status: 'Active', branchId: 1, lastLoginAt: null, createdAt: '2026-01-03T08:00:00.000Z', updatedAt: '2026-01-03T08:00:00.000Z' }
];
const getRoleById = id => mockRoles.find(role => Number(role.id) === Number(id)) || null;
const getUserRole = user => getRoleById(user?.roleId);
const userInitials = name => String(name || '').trim().split(/\s+/).filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase() || 'U';
const normalizeMockUsers = () => mockUsers.forEach(user => {
  const legacyRole = mockRoles.find(role => role.code === user.roleCode || role.name === user.role);
  const role = getRoleById(user.roleId) || legacyRole || mockRoles[0];
  user.roleId = role.id;
  user.role = role.name;
  user.roleCode = role.code;
  user.password = user.password ?? user.demoPassword ?? '';
  user.username = user.username ?? '';
  user.phone = user.phone ?? '';
  user.profileImage = user.profileImage ?? null;
  user.initials = user.initials || userInitials(user.name);
  user.createdAt = user.createdAt || new Date().toISOString();
  user.updatedAt = user.updatedAt || user.createdAt;
  user.lastLoginAt = user.lastLoginAt ?? null;
  if (role.code === 'ADMIN') user.branchId = null;
  delete user.demoPassword;
});
normalizeMockUsers();

const demoNow = new Date();
const demoYear = demoNow.getFullYear();
const atDemoDate = (offset, hour = 10, minute = 0) => {
  const date = new Date(demoNow);
  date.setDate(date.getDate() + offset);
  date.setHours(hour, minute, 0, 0);
  return date.toISOString();
};
const reference = (prefix, id) => `${prefix}-${demoYear}-${String(id).padStart(6, '0')}`;

const mockBranches = [
  { id: 1, name: 'Main Branch', code: 'MAIN', phone: '+256 700 214 883', email: 'main@pharmacare.demo', address: 'Kampala Road, Kampala', status: 'Active', isMain: true, createdAt: atDemoDate(-365), updatedAt: atDemoDate(-5) },
  { id: 2, name: 'Ntinda Branch', code: 'NTD', phone: '+256 700 214 884', email: 'ntinda@pharmacare.demo', address: 'Ntinda Trading Centre, Kampala', status: 'Active', isMain: false, createdAt: atDemoDate(-90), updatedAt: atDemoDate(-2) }
];

const mockCategories = [
  { id: 1, name: 'Analgesics', description: 'Medicines for pain, fever and inflammation relief.', status: 'Active', createdAt: atDemoDate(-180), updatedAt: atDemoDate(-6) },
  { id: 2, name: 'Antibiotics', description: 'Antibacterial medicines for approved infections.', status: 'Active', createdAt: atDemoDate(-175), updatedAt: atDemoDate(-9) },
  { id: 3, name: 'Vitamins', description: 'Vitamins and nutritional supplements.', status: 'Active', createdAt: atDemoDate(-160), updatedAt: atDemoDate(-4) },
  { id: 4, name: 'Digestive Health', description: 'Medicines for stomach and digestive care.', status: 'Active', createdAt: atDemoDate(-150), updatedAt: atDemoDate(-12) },
  { id: 5, name: 'Antimalarials', description: 'Medicines used in malaria treatment.', status: 'Active', createdAt: atDemoDate(-140), updatedAt: atDemoDate(-14) },
  { id: 6, name: 'Cough & Cold', description: 'Relief for common cough and cold symptoms.', status: 'Active', createdAt: atDemoDate(-132), updatedAt: atDemoDate(-22) },
  { id: 7, name: 'Allergy Relief', description: 'Antihistamine and allergy symptom relief medicines.', status: 'Active', createdAt: atDemoDate(-118), updatedAt: atDemoDate(-18) },
  { id: 8, name: 'Skin Care', description: 'Topical medicines and skin treatment products.', status: 'Inactive', createdAt: atDemoDate(-106), updatedAt: atDemoDate(-31) },
  { id: 9, name: 'First Aid', description: 'Essential items for minor injuries and wound care.', status: 'Active', createdAt: atDemoDate(-94), updatedAt: atDemoDate(-11) },
  { id: 10, name: 'Diabetes Care', description: 'Medicines and supplies used in diabetes care.', status: 'Active', createdAt: atDemoDate(-82), updatedAt: atDemoDate(-16) },
  { id: 11, name: 'Cardiovascular', description: 'Medicines supporting heart and blood pressure care.', status: 'Inactive', createdAt: atDemoDate(-70), updatedAt: atDemoDate(-27) },
  { id: 12, name: "Children's Medicines", description: 'Age-appropriate medicines for paediatric care.', status: 'Active', createdAt: atDemoDate(-58), updatedAt: atDemoDate(-8) }
];
const mockMedicines = [
  { id: 101, categoryId: 1, name: 'Panadol', genericName: 'Paracetamol', dosageForm: 'Tablet', strength: '500 mg', unit: 'Tablet', sellingPrice: 3000, reorderLevel: 30, description: 'Relief of mild to moderate pain and fever.', status: 'Active', createdAt: atDemoDate(-180), updatedAt: atDemoDate(-6) },
  { id: 102, categoryId: 2, name: 'Amoxicillin', genericName: 'Amoxicillin', dosageForm: 'Capsule', strength: '500 mg', unit: 'Capsule', sellingPrice: 8000, reorderLevel: 20, description: 'Antibiotic medicine for approved bacterial infections.', status: 'Active', createdAt: atDemoDate(-175), updatedAt: atDemoDate(-8) },
  { id: 103, categoryId: 3, name: 'Vitamin C', genericName: 'Ascorbic Acid', dosageForm: 'Tablet', strength: '1000 mg', unit: 'Tablet', sellingPrice: 5000, reorderLevel: 15, description: 'Vitamin supplement for nutritional support.', status: 'Active', createdAt: atDemoDate(-170), updatedAt: atDemoDate(-5) },
  { id: 104, categoryId: 1, name: 'Cetirizine', genericName: 'Cetirizine Hydrochloride', dosageForm: 'Tablet', strength: '10 mg', unit: 'Tablet', sellingPrice: 4500, reorderLevel: 15, description: 'Antihistamine for allergy symptom relief.', status: 'Active', createdAt: atDemoDate(-165), updatedAt: atDemoDate(-11) },
  { id: 105, categoryId: 4, name: 'Oral Rehydration Salts', genericName: 'Oral Rehydration Salts', dosageForm: 'Powder', strength: 'Standard sachet', unit: 'Sachet', sellingPrice: 2500, reorderLevel: 15, description: 'Oral rehydration support for fluid replacement.', status: 'Active', createdAt: atDemoDate(-155), updatedAt: atDemoDate(-10) },
  { id: 106, categoryId: 2, name: 'Coartem', genericName: 'Artemether / Lumefantrine', dosageForm: 'Tablet', strength: '20/120 mg', unit: 'Tablet', sellingPrice: 12000, reorderLevel: 12, description: 'Antimalarial combination medicine.', status: 'Active', createdAt: atDemoDate(-150), updatedAt: atDemoDate(-13) },
  { id: 107, categoryId: 4, name: 'Omeprazole', genericName: 'Omeprazole', dosageForm: 'Capsule', strength: '20 mg', unit: 'Capsule', sellingPrice: 6500, reorderLevel: 20, description: 'Acid-reducing medicine for gastric care.', status: 'Active', createdAt: atDemoDate(-145), updatedAt: atDemoDate(-17) },
  { id: 108, categoryId: 1, name: 'Ibuprofen', genericName: 'Ibuprofen', dosageForm: 'Tablet', strength: '400 mg', unit: 'Tablet', sellingPrice: 3500, reorderLevel: 25, description: 'Anti-inflammatory pain relief medicine.', status: 'Active', createdAt: atDemoDate(-140), updatedAt: atDemoDate(-9) },
  { id: 109, categoryId: 3, name: 'Zinc Sulphate', genericName: 'Zinc Sulphate', dosageForm: 'Tablet', strength: '20 mg', unit: 'Tablet', sellingPrice: 4000, reorderLevel: 12, description: 'Zinc supplement for nutritional care.', status: 'Active', createdAt: atDemoDate(-130), updatedAt: atDemoDate(-15) },
  { id: 110, categoryId: 2, name: 'Fluconazole', genericName: 'Fluconazole', dosageForm: 'Capsule', strength: '150 mg', unit: 'Capsule', sellingPrice: 9000, reorderLevel: 10, description: 'Antifungal medicine for approved use.', status: 'Inactive', createdAt: atDemoDate(-120), updatedAt: atDemoDate(-30) }
];
const mockBatches = [
  { id: 201, medicineId: 101, supplierId: 301, purchaseId: 1, batchNumber: 'PAN-2601', quantityReceived: 50, quantityRemaining: 40, receivedDate: atDemoDate(-20), expiryDate: atDemoDate(70), purchaseCost: 1800 }, { id: 202, medicineId: 101, supplierId: 301, purchaseId: 1, batchNumber: 'PAN-2512', quantityReceived: 12, quantityRemaining: 6, receivedDate: atDemoDate(-35), expiryDate: atDemoDate(12), purchaseCost: 1800 },
  { id: 203, medicineId: 102, supplierId: 302, purchaseId: 2, batchNumber: 'AMX-2409', quantityReceived: 40, quantityRemaining: 10, receivedDate: atDemoDate(-18), expiryDate: atDemoDate(25), purchaseCost: 5200 }, { id: 204, medicineId: 103, supplierId: 303, purchaseId: 3, batchNumber: 'VTC-2503', quantityReceived: 30, quantityRemaining: 0, receivedDate: atDemoDate(-44), expiryDate: atDemoDate(50), purchaseCost: 2900 },
  { id: 205, medicineId: 104, supplierId: 301, purchaseId: 1, batchNumber: 'CET-2411', quantityReceived: 20, quantityRemaining: 18, receivedDate: atDemoDate(-56), expiryDate: atDemoDate(-3), purchaseCost: 2700 }, { id: 206, medicineId: 104, supplierId: 301, purchaseId: 1, batchNumber: 'CET-2505', quantityReceived: 15, quantityRemaining: 8, receivedDate: atDemoDate(-15), expiryDate: atDemoDate(20), purchaseCost: 2700 },
  { id: 207, medicineId: 105, supplierId: 301, purchaseId: 1, batchNumber: 'ORS-2502', quantityReceived: 30, quantityRemaining: 11, receivedDate: atDemoDate(-14), expiryDate: atDemoDate(9), purchaseCost: 1100 }, { id: 208, medicineId: 106, supplierId: 302, purchaseId: 2, batchNumber: 'COA-2508', quantityReceived: 35, quantityRemaining: 30, receivedDate: atDemoDate(-22), expiryDate: atDemoDate(100), purchaseCost: 8500 },
  { id: 209, medicineId: 107, supplierId: 301, purchaseId: 1, batchNumber: 'OME-2504', quantityReceived: 25, quantityRemaining: 18, receivedDate: atDemoDate(-19), expiryDate: atDemoDate(45), purchaseCost: 3900 }, { id: 210, medicineId: 108, supplierId: 301, purchaseId: 4, batchNumber: 'IBU-2507', quantityReceived: 60, quantityRemaining: 50, receivedDate: atDemoDate(-16), expiryDate: atDemoDate(30), purchaseCost: 2100 },
  { id: 211, medicineId: 109, supplierId: 303, purchaseId: 3, batchNumber: 'ZNC-2410', quantityReceived: 24, quantityRemaining: 24, receivedDate: atDemoDate(-38), expiryDate: atDemoDate(-1), purchaseCost: 2200 }, { id: 212, medicineId: 110, supplierId: 302, purchaseId: 2, batchNumber: 'FLU-2501', quantityReceived: 18, quantityRemaining: 14, receivedDate: atDemoDate(-13), expiryDate: atDemoDate(55), purchaseCost: 6100 }
];
const mockSuppliers = [
  { id: 301, name: 'MediSource Uganda', contactPerson: 'Anne Nakato', phone: '+256 700 214 883', email: 'orders@medisource.demo', address: 'Plot 18, Nkrumah Road, Kampala', notes: 'Primary source for general medicines.', status: 'Active', createdAt: atDemoDate(-210), updatedAt: atDemoDate(-3) },
  { id: 302, name: 'Kampala Pharma Supplies', contactPerson: 'James Okello', phone: '+256 772 410 246', email: 'sales@kampharma.demo', address: 'Lumumba Avenue, Kampala', notes: '', status: 'Active', createdAt: atDemoDate(-196), updatedAt: atDemoDate(-8) },
  { id: 303, name: 'HealthFirst Distributors', contactPerson: 'Sarah Namusoke', phone: '+256 758 631 902', email: 'contact@healthfirst.demo', address: 'Jinja Road, Nakawa, Kampala', notes: 'Vitamin and wellness product distributor.', status: 'Active', createdAt: atDemoDate(-184), updatedAt: atDemoDate(-14) },
  { id: 304, name: 'Pearl Medical Wholesalers', contactPerson: 'Isaac Muwonge', phone: '+256 704 871 556', email: 'orders@pearlmedical.demo', address: 'Industrial Area, Kampala', notes: '', status: 'Active', createdAt: atDemoDate(-171), updatedAt: atDemoDate(-21) },
  { id: 305, name: 'Victoria Health Traders', contactPerson: 'Ruth Achieng', phone: '+256 787 325 614', email: 'ruth@victoriahealth.demo', address: 'Ggaba Road, Kampala', notes: 'Preferred contact via phone.', status: 'Active', createdAt: atDemoDate(-159), updatedAt: atDemoDate(-17) },
  { id: 306, name: 'NileCare Pharmaceuticals', contactPerson: 'Martin Ouma', phone: '+256 751 448 120', email: 'supply@nilecare.demo', address: 'Main Street, Jinja', notes: '', status: 'Inactive', createdAt: atDemoDate(-148), updatedAt: atDemoDate(-42) },
  { id: 307, name: 'Crestline Medical Depot', contactPerson: 'Grace Atwine', phone: '+256 759 716 441', email: 'hello@crestline.demo', address: 'Kira Road, Kamwokya, Kampala', notes: '', status: 'Active', createdAt: atDemoDate(-136), updatedAt: atDemoDate(-9) },
  { id: 308, name: 'WellSpring Pharmacy Network', contactPerson: 'David Kato', phone: '+256 780 509 237', email: 'procurement@wellspring.demo', address: 'Bombo Road, Kawempe, Kampala', notes: '', status: 'Active', createdAt: atDemoDate(-125), updatedAt: atDemoDate(-27) },
  { id: 309, name: 'Evergreen Health Solutions', contactPerson: 'Miriam Namuli', phone: '+256 706 882 411', email: 'orders@evergreen.demo', address: 'Mukono Town, Mukono', notes: 'Call ahead for stock confirmation.', status: 'Inactive', createdAt: atDemoDate(-112), updatedAt: atDemoDate(-36) },
  { id: 310, name: 'Lakeview Medical Supplies', contactPerson: 'Peter Okello', phone: '+256 775 390 080', email: 'sales@lakeviewmedical.demo', address: 'Entebbe Road, Kajjansi', notes: '', status: 'Active', createdAt: atDemoDate(-96), updatedAt: atDemoDate(-12) },
  { id: 311, name: 'Unity Drug Distributors', contactPerson: 'Fatima Nakitende', phone: '+256 741 655 729', email: 'contact@unitydrug.demo', address: 'Masaka Road, Kampala', notes: '', status: 'Active', createdAt: atDemoDate(-82), updatedAt: atDemoDate(-5) },
  { id: 312, name: 'CareBridge Medical Traders', contactPerson: 'Joseph Ssemanda', phone: '+256 770 241 560', email: 'orders@carebridge.demo', address: 'Kira Municipality, Wakiso', notes: '', status: 'Inactive', createdAt: atDemoDate(-68), updatedAt: atDemoDate(-30) }
];
const mockCustomers = [
  { id: 401, name: 'Grace Namuli', phone: '0700000101', email: 'grace.namuli@example.test', address: 'Ntinda, Kampala', notes: 'Prefers mobile-money receipts.', status: 'Active', createdAt: atDemoDate(-130), updatedAt: atDemoDate(-8) },
  { id: 402, name: 'Brian Ssemanda', phone: '0700000102', email: 'brian.ssemanda@example.test', address: 'Kira, Wakiso', notes: '', status: 'Active', createdAt: atDemoDate(-117), updatedAt: atDemoDate(-12) },
  { id: 403, name: 'Amina Kato', phone: '0700000103', email: 'amina.kato@example.test', address: 'Makindye, Kampala', notes: 'Contact by phone before collection.', status: 'Active', createdAt: atDemoDate(-106), updatedAt: atDemoDate(-17) },
  { id: 404, name: 'Peter Okot', phone: '0700000104', email: '', address: 'Bweyogerere, Wakiso', notes: '', status: 'Active', createdAt: atDemoDate(-95), updatedAt: atDemoDate(-21) },
  { id: 405, name: 'Esther Nabirye', phone: '0700000105', email: 'esther.nabirye@example.test', address: 'Najjanankumbi, Kampala', notes: '', status: 'Active', createdAt: atDemoDate(-84), updatedAt: atDemoDate(-24) },
  { id: 406, name: 'Joseph Muwanga', phone: '0700000106', email: '', address: 'Nansana, Wakiso', notes: 'Address confirmed at registration.', status: 'Inactive', createdAt: atDemoDate(-73), updatedAt: atDemoDate(-31) },
  { id: 407, name: 'Lilian Atwine', phone: '0700000107', email: 'lilian.atwine@example.test', address: 'Bugolobi, Kampala', notes: '', status: 'Active', createdAt: atDemoDate(-61), updatedAt: atDemoDate(-19) },
  { id: 408, name: 'Michael Ocen', phone: '0700000108', email: 'michael.ocen@example.test', address: 'Kawempe, Kampala', notes: '', status: 'Active', createdAt: atDemoDate(-49), updatedAt: atDemoDate(-14) },
  { id: 409, name: 'Ruth Nansubuga', phone: '0700000109', email: '', address: 'Mengo, Kampala', notes: 'Customer record retained for future sales.', status: 'Inactive', createdAt: atDemoDate(-37), updatedAt: atDemoDate(-28) }
];
const mockPurchases = [
  { id: 1, supplierId: 301, createdBy: 1, receivedBy: 1, purchaseReference: reference('PUR', 1), supplierInvoiceNumber: 'MSU-2601', purchaseDate: atDemoDate(-60, 9), status: 'Received', subtotal: 336600, totalAmount: 336600, notes: 'Historical procurement receipt.', receivedAt: atDemoDate(-14, 10), createdAt: atDemoDate(-60, 9), updatedAt: atDemoDate(-14, 10) },
  { id: 2, supplierId: 302, createdBy: 1, receivedBy: 2, purchaseReference: reference('PUR', 2), supplierInvoiceNumber: 'KPS-2602', purchaseDate: atDemoDate(-40, 9), status: 'Received', subtotal: 615300, totalAmount: 615300, notes: 'Historical procurement receipt.', receivedAt: atDemoDate(-13, 10), createdAt: atDemoDate(-40, 9), updatedAt: atDemoDate(-13, 10) },
  { id: 3, supplierId: 303, createdBy: 1, receivedBy: 1, purchaseReference: reference('PUR', 3), supplierInvoiceNumber: 'HFD-2603', purchaseDate: atDemoDate(-50, 9), status: 'Received', subtotal: 139800, totalAmount: 139800, notes: 'Historical procurement receipt.', receivedAt: atDemoDate(-38, 10), createdAt: atDemoDate(-50, 9), updatedAt: atDemoDate(-38, 10) },
  { id: 4, supplierId: 301, createdBy: 1, receivedBy: 1, purchaseReference: reference('PUR', 4), supplierInvoiceNumber: 'MSU-2604', purchaseDate: atDemoDate(-25, 9), status: 'Received', subtotal: 126000, totalAmount: 126000, notes: 'Historical procurement receipt.', receivedAt: atDemoDate(-16, 10), createdAt: atDemoDate(-25, 9), updatedAt: atDemoDate(-16, 10) },
  { id: 5, supplierId: 301, createdBy: 1, receivedBy: null, purchaseReference: reference('PUR', 5), supplierInvoiceNumber: 'MSU-DRAFT-05', purchaseDate: atDemoDate(-2, 9), status: 'Draft', subtotal: 78900, totalAmount: 78900, notes: 'Awaiting full stock receiving.', receivedAt: null, createdAt: atDemoDate(-2, 9), updatedAt: atDemoDate(-2, 9) },
  { id: 6, supplierId: 302, createdBy: 1, receivedBy: null, purchaseReference: reference('PUR', 6), supplierInvoiceNumber: 'KPS-CANCEL-06', purchaseDate: atDemoDate(-6, 9), status: 'Cancelled', subtotal: 104000, totalAmount: 104000, notes: 'Supplier order cancelled before receiving.', receivedAt: null, createdAt: atDemoDate(-6, 9), updatedAt: atDemoDate(-5, 11) }
];
const mockPurchaseItems = [
  ...mockBatches.map((batch, index) => ({ id: 1001 + index, purchaseId: batch.purchaseId, medicineId: batch.medicineId, quantityOrdered: batch.quantityReceived, quantityReceived: batch.quantityReceived, unitCost: batch.purchaseCost, lineTotal: batch.quantityReceived * batch.purchaseCost, batchNumber: batch.batchNumber, manufactureDate: null, expiryDate: batch.expiryDate, notes: 'Historical received line.', createdAt: batch.receivedDate, updatedAt: batch.receivedDate })),
  { id: 1013, purchaseId: 5, medicineId: 101, quantityOrdered: 18, quantityReceived: 0, unitCost: 1850, lineTotal: 33300, batchNumber: null, manufactureDate: null, expiryDate: null, notes: '', createdAt: atDemoDate(-2, 9), updatedAt: atDemoDate(-2, 9) },
  { id: 1014, purchaseId: 5, medicineId: 107, quantityOrdered: 12, quantityReceived: 0, unitCost: 3800, lineTotal: 45600, batchNumber: null, manufactureDate: null, expiryDate: null, notes: '', createdAt: atDemoDate(-2, 9), updatedAt: atDemoDate(-2, 9) },
  { id: 1015, purchaseId: 6, medicineId: 103, quantityOrdered: 20, quantityReceived: 0, unitCost: 3200, lineTotal: 64000, batchNumber: null, manufactureDate: null, expiryDate: null, notes: '', createdAt: atDemoDate(-6, 9), updatedAt: atDemoDate(-6, 9) },
  { id: 1016, purchaseId: 6, medicineId: 109, quantityOrdered: 20, quantityReceived: 0, unitCost: 2000, lineTotal: 40000, batchNumber: null, manufactureDate: null, expiryDate: null, notes: '', createdAt: atDemoDate(-6, 9), updatedAt: atDemoDate(-6, 9) }
];
mockBatches.forEach((batch, index) => { batch.purchaseItemId = 1001 + index; });
mockPurchases.forEach(purchase => { purchase.items = mockPurchaseItems.filter(item => item.purchaseId === purchase.id); });

/*
 * Historical receipts are normalized as Purchase Item -> many Medicine Batches.
 * The seed above deliberately supplies the physical batches first; this block
 * groups like medicine/cost orders without merging or deleting any batches.
 */
const normalizedHistoricalPurchaseItems = [
  { id: 1001, purchaseId: 1, medicineId: 101, quantityOrdered: 62, quantityReceived: 62, unitCost: 1800, lineTotal: 111600 },
  { id: 1002, purchaseId: 2, medicineId: 102, quantityOrdered: 40, quantityReceived: 40, unitCost: 5200, lineTotal: 208000 },
  { id: 1003, purchaseId: 3, medicineId: 103, quantityOrdered: 30, quantityReceived: 30, unitCost: 2900, lineTotal: 87000 },
  { id: 1004, purchaseId: 1, medicineId: 104, quantityOrdered: 35, quantityReceived: 35, unitCost: 2700, lineTotal: 94500 },
  { id: 1005, purchaseId: 1, medicineId: 105, quantityOrdered: 30, quantityReceived: 30, unitCost: 1100, lineTotal: 33000 },
  { id: 1006, purchaseId: 2, medicineId: 106, quantityOrdered: 35, quantityReceived: 35, unitCost: 8500, lineTotal: 297500 },
  { id: 1007, purchaseId: 1, medicineId: 107, quantityOrdered: 25, quantityReceived: 25, unitCost: 3900, lineTotal: 97500 },
  { id: 1008, purchaseId: 4, medicineId: 108, quantityOrdered: 60, quantityReceived: 60, unitCost: 2100, lineTotal: 126000 },
  { id: 1009, purchaseId: 3, medicineId: 109, quantityOrdered: 24, quantityReceived: 24, unitCost: 2200, lineTotal: 52800 },
  { id: 1010, purchaseId: 2, medicineId: 110, quantityOrdered: 18, quantityReceived: 18, unitCost: 6100, lineTotal: 109800 },
  { id: 1011, purchaseId: 5, medicineId: 101, quantityOrdered: 18, quantityReceived: 0, unitCost: 1850, lineTotal: 33300 },
  { id: 1012, purchaseId: 5, medicineId: 107, quantityOrdered: 12, quantityReceived: 0, unitCost: 3800, lineTotal: 45600 },
  { id: 1013, purchaseId: 6, medicineId: 103, quantityOrdered: 20, quantityReceived: 0, unitCost: 3200, lineTotal: 64000 },
  { id: 1014, purchaseId: 6, medicineId: 109, quantityOrdered: 20, quantityReceived: 0, unitCost: 2000, lineTotal: 40000 }
].map(item => ({ ...item, manufactureDate: null, notes: 'Historical procurement item.', createdAt: atDemoDate(-14), updatedAt: atDemoDate(-14) }));
const batchPurchaseItems = { 201: 1001, 202: 1001, 203: 1002, 204: 1003, 205: 1004, 206: 1004, 207: 1005, 208: 1006, 209: 1007, 210: 1008, 211: 1009, 212: 1010 };
mockPurchaseItems.splice(0, mockPurchaseItems.length, ...normalizedHistoricalPurchaseItems);
mockBatches.forEach(batch => { batch.purchaseItemId = batchPurchaseItems[batch.id]; batch.manufactureDate = null; });
mockPurchases.forEach(purchase => { purchase.items = mockPurchaseItems.filter(item => item.purchaseId === purchase.id); });
const createSale = (id, userId, customerId, paymentMethod, daysAgo, hour, items, status = 'Completed') => ({ id, reference: reference('SAL', id), userId, customerId, prescriptionId: null, paymentMethod, soldAt: atDemoDate(daysAgo, hour, 15), status, items: items.map(([medicineId, quantity, unitPrice]) => ({ medicineId, quantity, unitPrice })), totalAmount: items.reduce((sum, [, quantity, unitPrice]) => sum + quantity * unitPrice, 0) });
/* Synthetic historical bundles are aligned to the physical SALE / OUT ledger below. */
const mockSales = [
  createSale(1, 3, 401, 'Cash', 0, 9, [[110, 4, 9000]]),
  createSale(2, 2, 402, 'Mobile Money', 0, 10, [[104, 2, 4500]]),
  createSale(3, 3, 403, 'Cash', 0, 11, [[101, 6, 3000]]),
  createSale(4, 1, 404, 'Mobile Money', 0, 12, [[106, 5, 12000]]),
  createSale(5, 3, 401, 'Cash', 0, 13, [[107, 7, 6500]]),
  createSale(6, 3, 402, 'Mobile Money', 0, 14, [[101, 10, 3000]]),
  createSale(7, 2, 403, 'Cash', -1, 16, [[102, 20, 8000]]),
  createSale(8, 1, 404, 'Mobile Money', -1, 12, [[103, 30, 5000]]),
  createSale(9, 3, 401, 'Cash', -2, 10, [[104, 5, 4500]]),
  createSale(10, 3, 402, 'Cash', -3, 15, [[105, 15, 2500]]),
  createSale(11, 1, 403, 'Cash', -4, 11, [[108, 10, 3500]]),
  createSale(12, 3, 404, 'Mobile Money', 0, 15, [[103, 2, 5000]], 'Cancelled')
];
// Historical dispensed prescription 603 is linked to its original Sale record.
mockSales.find(sale => sale.id === 11).prescriptionId = 603;
const mockReceipts = mockSales.filter(sale => sale.status === 'Completed').map((sale, index) => ({ id: 501 + index, reference: reference('RCP', 501 + index), saleId: sale.id, issuedAt: sale.soldAt, totalAmount: sale.totalAmount }));
/* Normalized sales children; completed POS sales append to these authoritative collections. */
const mockSaleItems = mockSales.flatMap(sale => sale.items.map((item, index) => ({ id: (sale.id * 100) + index + 1, saleId: sale.id, medicineId: item.medicineId, quantity: item.quantity, unitPrice: item.unitPrice, lineTotal: item.quantity * item.unitPrice })));
const mockSaleItemBatches = [];
const mockPrescriptions = [
  { id: 601, customerId: 401, createdBy: 2, prescriptionReference: reference('PRE', 601), prescriberName: 'Dr. N. Kayondo', prescriptionDate: atDemoDate(0, 8, 30).slice(0, 10), status: 'Pending', notes: 'Review before dispensing.', createdAt: atDemoDate(0, 8, 30), updatedAt: atDemoDate(0, 8, 30) },
  { id: 602, customerId: 402, createdBy: 2, prescriptionReference: reference('PRE', 602), prescriberName: 'Dr. A. Mugisha', prescriptionDate: atDemoDate(-1, 13, 10).slice(0, 10), status: 'Processing', notes: '', createdAt: atDemoDate(-1, 13, 10), updatedAt: atDemoDate(-1, 13, 10) },
  { id: 603, customerId: 403, createdBy: 1, prescriptionReference: reference('PRE', 603), prescriberName: 'Dr. C. Nambi', prescriptionDate: atDemoDate(-2, 9, 20).slice(0, 10), status: 'Dispensed', notes: 'Dispensed through linked sale.', createdAt: atDemoDate(-2, 9, 20), updatedAt: atDemoDate(-2, 11, 0) },
  { id: 604, customerId: 404, createdBy: 2, prescriptionReference: reference('PRE', 604), prescriberName: 'Dr. D. Okello', prescriptionDate: atDemoDate(-3, 11, 15).slice(0, 10), status: 'Pending', notes: '', createdAt: atDemoDate(-3, 11, 15), updatedAt: atDemoDate(-3, 11, 15) },
  { id: 605, customerId: 405, createdBy: 1, prescriptionReference: reference('PRE', 605), prescriberName: 'Dr. R. Achieng', prescriptionDate: atDemoDate(-4, 14, 0).slice(0, 10), status: 'Cancelled', notes: 'Cancelled before dispensing.', createdAt: atDemoDate(-4, 14, 0), updatedAt: atDemoDate(-4, 15, 0) },
  { id: 606, customerId: 407, createdBy: 2, prescriptionReference: reference('PRE', 606), prescriberName: 'Dr. P. Atwine', prescriptionDate: atDemoDate(-5, 10, 40).slice(0, 10), status: 'Processing', notes: '', createdAt: atDemoDate(-5, 10, 40), updatedAt: atDemoDate(-5, 10, 40) },
  { id: 607, customerId: null, createdBy: 2, prescriptionReference: reference('PRE', 607), prescriberName: 'Dr. E. Namusoke', prescriptionDate: atDemoDate(-6, 9, 0).slice(0, 10), status: 'Pending', notes: 'No customer link provided.', createdAt: atDemoDate(-6, 9, 0), updatedAt: atDemoDate(-6, 9, 0) }
];
const mockPrescriptionItems = [
  { id: 801, prescriptionId: 601, medicineId: 102, quantity: 14, dosageInstructions: 'Take one capsule every 8 hours.', duration: '5 days', notes: '', createdAt: atDemoDate(0, 8, 30), updatedAt: atDemoDate(0, 8, 30) },
  { id: 802, prescriptionId: 602, medicineId: 107, quantity: 7, dosageInstructions: 'Take one capsule once daily before meals.', duration: '7 days', notes: '', createdAt: atDemoDate(-1, 13, 10), updatedAt: atDemoDate(-1, 13, 10) },
  { id: 803, prescriptionId: 603, medicineId: 108, quantity: 10, dosageInstructions: 'Take one tablet every 8 hours after meals.', duration: '4 days', notes: '', createdAt: atDemoDate(-2, 9, 20), updatedAt: atDemoDate(-2, 9, 20) },
  { id: 804, prescriptionId: 604, medicineId: 101, quantity: 8, dosageInstructions: 'Take one tablet every 6 hours as directed.', duration: '2 days', notes: '', createdAt: atDemoDate(-3, 11, 15), updatedAt: atDemoDate(-3, 11, 15) },
  { id: 805, prescriptionId: 605, medicineId: 103, quantity: 6, dosageInstructions: 'Take one tablet once daily.', duration: '6 days', notes: '', createdAt: atDemoDate(-4, 14, 0), updatedAt: atDemoDate(-4, 14, 0) },
  { id: 806, prescriptionId: 606, medicineId: 105, quantity: 4, dosageInstructions: 'Dissolve one sachet after each loose stool.', duration: '2 days', notes: '', createdAt: atDemoDate(-5, 10, 40), updatedAt: atDemoDate(-5, 10, 40) },
  { id: 807, prescriptionId: 607, medicineId: 104, quantity: 2, dosageInstructions: 'Take one tablet at night.', duration: '2 days', notes: '', createdAt: atDemoDate(-6, 9, 0), updatedAt: atDemoDate(-6, 9, 0) }
];
/*
 * The movement ledger explains the approved batch balances. Batch quantityRemaining
 * remains the authoritative current stock source; this immutable mock collection is
 * the audit trail that future controlled workflows will append to.
 */
const createStockMovement = (id, medicineId, medicineBatchId, userId, movementType, direction, quantity, referenceType, referenceId, referenceNumber, notes, daysAgo, hour, minute = 0) => ({
  id, medicineId, medicineBatchId, userId, movementType, direction, quantity, referenceType, referenceId, referenceNumber, notes, occurredAt: atDemoDate(daysAgo, hour, minute)
});
const mockStockMovements = [
  createStockMovement(701, 101, 201, 1, 'PURCHASE_RECEIPT', 'IN', 50, 'Purchase', 1, reference('PUR', 1), 'Initial received quantity recorded for this batch.', -20, 10, 0),
  createStockMovement(702, 101, 202, 1, 'ADJUSTMENT_IN', 'IN', 12, 'Adjustment', 901, reference('ADJ', 901), 'Opening stock balance imported for this batch.', -35, 10, 0),
  createStockMovement(703, 102, 203, 2, 'PURCHASE_RECEIPT', 'IN', 40, 'Purchase', 2, reference('PUR', 2), 'Initial received quantity recorded for this batch.', -18, 10, 5),
  createStockMovement(704, 103, 204, 1, 'ADJUSTMENT_IN', 'IN', 30, 'Adjustment', 902, reference('ADJ', 902), 'Opening stock balance imported for this batch.', -44, 10, 0),
  createStockMovement(705, 104, 205, 2, 'ADJUSTMENT_IN', 'IN', 20, 'Adjustment', 903, reference('ADJ', 903), 'Opening stock balance imported for this batch.', -56, 10, 0),
  createStockMovement(706, 104, 206, 2, 'PURCHASE_RECEIPT', 'IN', 15, 'Purchase', 1, reference('PUR', 1), 'Initial received quantity recorded for this batch.', -15, 10, 15),
  createStockMovement(707, 105, 207, 1, 'ADJUSTMENT_IN', 'IN', 30, 'Adjustment', 904, reference('ADJ', 904), 'Opening stock balance imported for this batch.', -14, 10, 0),
  createStockMovement(708, 106, 208, 2, 'PURCHASE_RECEIPT', 'IN', 35, 'Purchase', 2, reference('PUR', 2), 'Initial received quantity recorded for this batch.', -22, 10, 10),
  createStockMovement(709, 107, 209, 1, 'PURCHASE_RECEIPT', 'IN', 25, 'Purchase', 1, reference('PUR', 1), 'Initial received quantity recorded for this batch.', -19, 10, 20),
  createStockMovement(710, 108, 210, 1, 'ADJUSTMENT_IN', 'IN', 60, 'Adjustment', 905, reference('ADJ', 905), 'Opening stock balance imported for this batch.', -16, 10, 0),
  createStockMovement(711, 109, 211, 2, 'ADJUSTMENT_IN', 'IN', 24, 'Adjustment', 906, reference('ADJ', 906), 'Opening stock balance imported for this batch.', -38, 10, 0),
  createStockMovement(712, 110, 212, 1, 'PURCHASE_RECEIPT', 'IN', 18, 'Purchase', 2, reference('PUR', 2), 'Initial received quantity recorded for this batch.', -13, 10, 25),
  createStockMovement(713, 101, 201, 3, 'SALE', 'OUT', 6, 'Sale', 3, reference('SAL', 3), 'Dispensed through a completed sale.', 0, 11, 10),
  createStockMovement(714, 101, 201, 3, 'SALE', 'OUT', 4, 'Sale', 6, reference('SAL', 6), 'Second batch allocation for a completed multi-batch sale.', 0, 14, 5),
  createStockMovement(715, 101, 202, 3, 'SALE', 'OUT', 6, 'Sale', 6, reference('SAL', 6), 'Dispensed through a completed sale.', -2, 14, 10),
  createStockMovement(716, 102, 203, 2, 'SALE', 'OUT', 20, 'Sale', 7, reference('SAL', 7), 'Dispensed through completed sales.', -3, 15, 20),
  createStockMovement(717, 102, 203, 1, 'ADJUSTMENT_OUT', 'OUT', 10, 'Adjustment', 908, reference('ADJ', 908), 'Inventory correction after a counted variance.', -1, 16, 5),
  createStockMovement(718, 103, 204, 3, 'SALE', 'OUT', 30, 'Sale', 8, reference('SAL', 8), 'Dispensed through completed sales; batch is depleted.', -2, 12, 30),
  createStockMovement(719, 104, 205, 2, 'SALE', 'OUT', 2, 'Sale', 2, reference('SAL', 2), 'Dispensed before the batch expiry date.', -5, 11, 40),
  createStockMovement(720, 104, 206, 2, 'SALE', 'OUT', 5, 'Sale', 9, reference('SAL', 9), 'Dispensed through a completed sale.', -3, 10, 20),
  createStockMovement(721, 104, 206, 1, 'ADJUSTMENT_OUT', 'OUT', 2, 'Adjustment', 909, reference('ADJ', 909), 'Damaged stock correction after inspection.', -1, 13, 30),
  createStockMovement(722, 105, 207, 3, 'SALE', 'OUT', 15, 'Sale', 10, reference('SAL', 10), 'Dispensed through completed sales.', -3, 15, 30),
  createStockMovement(723, 105, 207, 1, 'ADJUSTMENT_OUT', 'OUT', 4, 'Adjustment', 910, reference('ADJ', 910), 'Damaged stock correction after inspection.', -1, 12, 10),
  createStockMovement(724, 106, 208, 1, 'SALE', 'OUT', 5, 'Sale', 4, reference('SAL', 4), 'Dispensed through completed sales.', -2, 12, 10),
  createStockMovement(725, 107, 209, 3, 'SALE', 'OUT', 7, 'Sale', 5, reference('SAL', 5), 'Dispensed through completed sales.', 0, 13, 5),
  createStockMovement(726, 108, 210, 3, 'SALE', 'OUT', 10, 'Sale', 11, reference('SAL', 11), 'Dispensed through completed sales.', -4, 11, 10),
  createStockMovement(727, 110, 212, 3, 'SALE', 'OUT', 4, 'Sale', 1, reference('SAL', 1), 'Dispensed through a completed sale.', 0, 9, 10)
];
/* Every historic batch receipt carries its own Purchase / IN audit entry. */
mockStockMovements.forEach(movement => {
  const batch = mockBatches.find(item => item.id === movement.medicineBatchId);
  if (batch && movement.direction === 'IN' && batchPurchaseItems[batch.id]) {
    movement.movementType = 'PURCHASE_RECEIPT';
    movement.referenceType = 'Purchase';
    movement.referenceId = batch.purchaseId;
    movement.referenceNumber = mockPurchases.find(purchase => purchase.id === batch.purchaseId)?.purchaseReference || movement.referenceNumber;
    movement.notes = 'Initial received quantity recorded for this purchase batch.';
  }
});

/* Phase 13 branch normalization: frozen history remains at Main Branch. */
const mainBranchId = 1;
const normalizeBranchHistory = () => {
  mockPurchases.forEach(record => { record.branchId ??= mainBranchId; });
  mockBatches.forEach(record => { record.branchId ??= mainBranchId; });
  mockStockMovements.forEach(record => { record.branchId ??= mainBranchId; });
  mockSales.forEach(record => { record.branchId ??= mainBranchId; });
  mockPrescriptions.forEach(record => { record.branchId ??= mainBranchId; });
  mockReceipts.forEach(record => { record.branchId ??= mockSales.find(sale => sale.id === record.saleId)?.branchId || mainBranchId; });
};
normalizeBranchHistory();
const ensureSingleMainBranch = () => {
  const preferred = mockBranches.find(branch => branch.isMain) || mockBranches.find(branch => branch.status === 'Active') || mockBranches[0];
  mockBranches.forEach(branch => { branch.isMain = branch.id === preferred?.id; });
  if (preferred) preferred.status = 'Active';
};
ensureSingleMainBranch();
if (!mockPurchases.some(record => record.id === 7)) {
  const branchTwoPurchase = { id: 7, branchId: 2, supplierId: 301, createdBy: 1, receivedBy: 1, purchaseReference: reference('PUR', 7), supplierInvoiceNumber: 'NTD-INITIAL-01', purchaseDate: atDemoDate(-4), status: 'Received', subtotal: 180000, totalAmount: 180000, notes: 'Initial Ntinda Branch inventory fixture.', receivedAt: atDemoDate(-4), createdAt: atDemoDate(-5), updatedAt: atDemoDate(-4), items: [] };
  const branchTwoItem = { id: 1013, purchaseId: 7, medicineId: 101, quantityOrdered: 100, quantityReceived: 100, unitCost: 1800, lineTotal: 180000, manufactureDate: null, notes: 'Initial branch inventory.', createdAt: atDemoDate(-5), updatedAt: atDemoDate(-4) };
  branchTwoPurchase.items.push(branchTwoItem); mockPurchases.push(branchTwoPurchase); mockPurchaseItems.push(branchTwoItem);
  mockBatches.push({ id: 213, branchId: 2, medicineId: 101, purchaseItemId: 1013, supplierId: 301, purchaseId: 7, batchNumber: 'PAN-NTD-01', quantityReceived: 100, quantityRemaining: 100, receivedDate: atDemoDate(-4), expiryDate: atDemoDate(90), purchaseCost: 1800 });
  mockStockMovements.push({ id: 728, branchId: 2, medicineId: 101, medicineBatchId: 213, userId: 1, movementType: 'PURCHASE_RECEIPT', direction: 'IN', quantity: 100, referenceType: 'Purchase', referenceId: 7, referenceNumber: branchTwoPurchase.purchaseReference, notes: 'Initial branch inventory receipt.', occurredAt: atDemoDate(-4) });
}

/*
 * UI-only transaction persistence. This is deliberately session-scoped: it
 * keeps a browser refresh from discarding completed mock work without adding
 * backend storage or claiming durable application persistence.
 */
const mockSettings = { id: 1, pharmacyName: 'PharmaCare Pharmacy', logoPath: null, phone: '+256 700 214 800', email: 'hello@pharmacare.demo', address: 'Kampala, Uganda', currencyCode: 'UGX', receiptHeader: '', receiptFooter: 'Thank you for choosing us.', defaultLowStockThreshold: null, expiryWarningDays: 30 };
const demoStateStorageKey = 'pharmacare-demo-state-v11';
const demoStateCollections = {
  users: mockUsers,
  branches: mockBranches,
  categories: mockCategories,
  medicines: mockMedicines,
  suppliers: mockSuppliers,
  customers: mockCustomers,
  purchases: mockPurchases,
  purchaseItems: mockPurchaseItems,
  batches: mockBatches,
  prescriptions: mockPrescriptions,
  prescriptionItems: mockPrescriptionItems,
  sales: mockSales,
  saleItems: mockSaleItems,
  saleItemBatches: mockSaleItemBatches,
  receipts: mockReceipts,
  stockMovements: mockStockMovements,
  settings: mockSettings
};
const replaceMockCollection = (target, records) => {
  if (Array.isArray(records)) target.splice(0, target.length, ...records);
};
const restoreDemoState = () => {
  try {
    const raw = sessionStorage.getItem(demoStateStorageKey);
    if (!raw) return;
    const saved = JSON.parse(raw);
    Object.entries(demoStateCollections).forEach(([key, collection]) => Array.isArray(collection) ? replaceMockCollection(collection, saved[key]) : Object.assign(collection, saved[key] || {}));
    normalizeMockUsers();
    mockPurchases.forEach(purchase => { purchase.items = mockPurchaseItems.filter(item => item.purchaseId === purchase.id); });
  } catch (_) {
    sessionStorage.removeItem(demoStateStorageKey);
  }
};
const persistDemoState = () => {
  try {
    const snapshot = Object.fromEntries(Object.entries(demoStateCollections).map(([key, collection]) => [key, collection]));
    sessionStorage.setItem(demoStateStorageKey, JSON.stringify(snapshot));
  } catch (_) {
    // The live, centralized mock state remains available if browser storage is unavailable.
  }
};
restoreDemoState();
normalizeBranchHistory();
ensureSingleMainBranch();
const ntindaOpeningMovement = mockStockMovements.find(movement => movement.branchId === 2 && movement.referenceType === 'Purchase' && movement.referenceId === 7);
if (ntindaOpeningMovement && mockStockMovements.some(movement => movement !== ntindaOpeningMovement && movement.id === ntindaOpeningMovement.id)) ntindaOpeningMovement.id = Math.max(0, ...mockStockMovements.map(movement => movement.id)) + 1;
window.addEventListener?.('beforeunload', persistDemoState);

/*
 * Rebuild legacy Sale Item -> Medicine Batch links strictly from the immutable
 * SALE / OUT ledger. This helper never changes stock, movements, Sales or Receipts.
 */
const historicalCompletedSaleIds = new Set(mockSales.filter(sale => sale.status === 'Completed').map(sale => sale.id));
const reconcileHistoricalSaleAllocations = () => {
  const report = { completedSalesAudited: 0, saleItemsAudited: 0, existingValidAllocationsPreserved: 0, missingAllocationsReconstructed: 0, multiBatchAllocationsReconstructed: 0, ambiguousRecords: [] };
  let nextAllocationId = Math.max(0, ...mockSaleItemBatches.map(allocation => allocation.id)) + 1;

  mockStockMovements.filter(movement => movement.movementType === 'SALE' && movement.direction === 'OUT').forEach(movement => {
    const referencedSale = mockSales.find(sale => sale.id === Number(movement.referenceId));
    if (!referencedSale) report.ambiguousRecords.push({ movementId: movement.id, reason: 'SALE / OUT movement references a missing Sale.' });
    else if (referencedSale.status !== 'Completed') report.ambiguousRecords.push({ saleId: referencedSale.id, movementId: movement.id, reason: 'Cancelled Sale has a stock-consuming movement.' });
    else if (historicalCompletedSaleIds.has(referencedSale.id) && movement.referenceNumber !== referencedSale.reference) report.ambiguousRecords.push({ saleId: referencedSale.id, movementId: movement.id, reason: 'Movement Sale reference does not match the referenced Sale.' });
  });

  mockSales.filter(sale => historicalCompletedSaleIds.has(sale.id)).forEach(sale => {
    report.completedSalesAudited += 1;
    const saleItems = mockSaleItems.filter(item => item.saleId === sale.id);
    const saleMovements = mockStockMovements.filter(movement => movement.movementType === 'SALE' && movement.direction === 'OUT' && Number(movement.referenceId) === sale.id && movement.referenceNumber === sale.reference);
    report.saleItemsAudited += saleItems.length;

    const duplicateMedicine = saleItems.find((item, index) => saleItems.findIndex(candidate => candidate.medicineId === item.medicineId) !== index);
    if (duplicateMedicine) {
      report.ambiguousRecords.push({ saleId: sale.id, saleItemId: duplicateMedicine.id, reason: 'Multiple Sale Items use the same Medicine and movements cannot distinguish them.' });
      return;
    }

    const unmatchedMovement = saleMovements.find(movement => !saleItems.some(item => item.medicineId === movement.medicineId));
    if (unmatchedMovement) {
      report.ambiguousRecords.push({ saleId: sale.id, movementId: unmatchedMovement.id, reason: 'SALE / OUT movement has no matching Sale Item Medicine.' });
      return;
    }

    saleItems.forEach(item => {
      const movements = saleMovements.filter(movement => movement.medicineId === item.medicineId);
      const groupedMovements = new Map();
      let invalidReason = '';
      movements.forEach(movement => {
        const batch = mockBatches.find(candidate => candidate.id === movement.medicineBatchId);
        if (!batch) invalidReason = `Movement ${movement.id} references a missing Batch.`;
        else if (batch.medicineId !== movement.medicineId) invalidReason = `Movement ${movement.id} Medicine does not match Batch ${batch.id}.`;
        else if (Number(batch.branchId) !== Number(sale.branchId) || Number(movement.branchId) !== Number(sale.branchId)) invalidReason = `Movement ${movement.id}, Batch ${batch.id}, and Sale ${sale.id} do not share one Branch.`;
        else groupedMovements.set(batch.id, (groupedMovements.get(batch.id) || 0) + movement.quantity);
      });
      const movementTotal = [...groupedMovements.values()].reduce((total, quantity) => total + quantity, 0);
      if (!movements.length) invalidReason = 'No matching SALE / OUT movement exists.';
      else if (movementTotal !== item.quantity) invalidReason = `Movement quantity ${movementTotal} does not equal Sale Item quantity ${item.quantity}.`;
      if (invalidReason) {
        report.ambiguousRecords.push({ saleId: sale.id, saleItemId: item.id, reason: invalidReason });
        return;
      }

      const existing = mockSaleItemBatches.filter(allocation => allocation.saleItemId === item.id);
      const existingByBatch = new Map();
      existing.forEach(allocation => existingByBatch.set(allocation.medicineBatchId, (existingByBatch.get(allocation.medicineBatchId) || 0) + allocation.quantity));
      const existingIsValid = existing.length > 0
        && [...groupedMovements].every(([batchId, quantity]) => existingByBatch.get(batchId) === quantity)
        && [...existingByBatch].every(([batchId, quantity]) => groupedMovements.get(batchId) === quantity);
      if (existingIsValid) {
        report.existingValidAllocationsPreserved += existing.length;
        return;
      }

      const inconsistentExisting = [...existingByBatch].find(([batchId, quantity]) => !groupedMovements.has(batchId) || quantity > groupedMovements.get(batchId));
      if (inconsistentExisting) {
        report.ambiguousRecords.push({ saleId: sale.id, saleItemId: item.id, reason: 'Existing allocation conflicts with the historical movement evidence.' });
        return;
      }

      let createdForItem = 0;
      groupedMovements.forEach((quantity, batchId) => {
        const missingQuantity = quantity - (existingByBatch.get(batchId) || 0);
        if (missingQuantity <= 0) return;
        mockSaleItemBatches.push({ id: nextAllocationId++, saleItemId: item.id, medicineBatchId: batchId, quantity: missingQuantity });
        report.missingAllocationsReconstructed += 1;
        createdForItem += 1;
      });
      if (createdForItem && groupedMovements.size > 1) report.multiBatchAllocationsReconstructed += 1;
    });
  });

  return report;
};
const historicalSaleAllocationAudit = reconcileHistoricalSaleAllocations();

const startOfDemoDay = () => { const date = new Date(demoNow); date.setHours(0, 0, 0, 0); return date; };
const startOfBatchExpiryDay = batch => { const source = new Date(batch.expiryDate); return new Date(source.getFullYear(), source.getMonth(), source.getDate()); };
const getBatchExpiryStatus = batch => {
  const days = Math.round((startOfBatchExpiryDay(batch) - startOfDemoDay()) / 86400000);
  return days < 0 ? 'Expired' : days <= mockSettings.expiryWarningDays ? 'Expiring Soon' : 'Safe';
};
const getDaysToExpiry = batch => Math.round((startOfBatchExpiryDay(batch) - startOfDemoDay()) / 86400000);
const demoUserId = Number(sessionStorage.getItem('pharmacare-demo-user-id')) || null;
const legacyDemoRole = sessionStorage.getItem('pharmacare-demo-role');
const currentUser = mockUsers.find(user => user.id === demoUserId) || mockUsers.find(user => getUserRole(user)?.code === legacyDemoRole) || null;
const activeBranchStorageKey = 'pharmacare-active-branch-id';
const currentRoleCode = getUserRole(currentUser)?.code || null;
const allowedBranchId = requested => currentRoleCode === 'ADMIN' ? Number(requested) : Number(currentUser?.branchId || mainBranchId);
let activeBranchId = allowedBranchId(sessionStorage.getItem(activeBranchStorageKey) || mainBranchId);
if (!mockBranches.some(branch => branch.id === activeBranchId && branch.status === 'Active')) activeBranchId = Number(currentUser?.branchId || mainBranchId);
const getActiveBranch = () => mockBranches.find(branch => branch.id === activeBranchId) || mockBranches.find(branch => branch.isMain);
const getBranchById = id => mockBranches.find(branch => Number(branch.id) === Number(id)) || null;
const setActiveBranch = id => { if (currentRoleCode !== 'ADMIN' && Number(id) !== Number(currentUser?.branchId)) return false; const branchId = allowedBranchId(id), branch = mockBranches.find(item => item.id === branchId && item.status === 'Active'); if (!branch) return false; activeBranchId = branch.id; sessionStorage.setItem(activeBranchStorageKey, String(activeBranchId)); return true; };
const inBranch = (record, branchId = activeBranchId) => Number(record.branchId) === Number(branchId);
const isActiveBranchAuthorized = () => { const branch = getActiveBranch(); return Boolean(branch && branch.status === 'Active' && (currentRoleCode === 'ADMIN' || Number(currentUser?.branchId) === Number(branch.id))); };
const isRecordInActiveBranch = record => Boolean(record && isActiveBranchAuthorized() && inBranch(record));
const getMedicineSaleableStock = (medicineId, branchId = activeBranchId) => mockBatches.filter(batch => inBranch(batch, branchId) && batch.medicineId === Number(medicineId) && batch.quantityRemaining > 0 && getBatchExpiryStatus(batch) !== 'Expired').reduce((total, batch) => total + batch.quantityRemaining, 0);
const getMedicinePhysicalStock = (medicineId, branchId = activeBranchId) => mockBatches.filter(batch => inBranch(batch, branchId) && batch.medicineId === Number(medicineId)).reduce((total, batch) => total + batch.quantityRemaining, 0);
const getMedicineStockStatus = (medicine, branchId = activeBranchId) => { const quantity = getMedicineSaleableStock(medicine.id, branchId); return quantity === 0 ? 'Out of Stock' : quantity <= medicine.reorderLevel ? 'Low Stock' : 'In Stock'; };
const getMedicineNearestExpiry = (medicineId, branchId = activeBranchId) => mockBatches.filter(batch => inBranch(batch, branchId) && batch.medicineId === Number(medicineId) && batch.quantityRemaining > 0 && getBatchExpiryStatus(batch) !== 'Expired').sort((a, b) => new Date(a.expiryDate) - new Date(b.expiryDate))[0] || null;
const getLowStockAlerts = (branchId = activeBranchId) => mockMedicines.filter(medicine => medicine.status === 'Active' && ['Low Stock', 'Out of Stock'].includes(getMedicineStockStatus(medicine, branchId)));
const getExpiryAlertBatches = (branchId = activeBranchId) => mockBatches.filter(batch => inBranch(batch, branchId) && batch.quantityRemaining > 0 && ['Expired', 'Expiring Soon'].includes(getBatchExpiryStatus(batch)));

window.PharmaCareState = {
  currentRole: currentRoleCode,
  currentUser,
  mockUsers,
  mockRoles,
  getRoleById,
  getUserRole,
  mockBranches,
  get activeBranchId() { return activeBranchId; },
  getActiveBranch,
  getBranchById,
  setActiveBranch,
  inBranch,
  isActiveBranchAuthorized,
  isRecordInActiveBranch,
  demoNow,
  mockCategories,
  mockMedicines,
  mockSuppliers,
  mockPurchases,
  mockPurchaseItems,
  mockBatches,
  mockSettings,
  getBatchExpiryStatus,
  getDaysToExpiry,
  getMedicineSaleableStock,
  getMedicinePhysicalStock,
  getMedicineStockStatus,
  getMedicineNearestExpiry,
  getLowStockAlerts,
  getExpiryAlertBatches,
  mockCustomers,
  mockPrescriptions,
  mockPrescriptionItems,
  mockSales,
  mockSaleItems,
  mockSaleItemBatches,
  reconcileHistoricalSaleAllocations,
  historicalSaleAllocationAudit,
  mockReceipts,
  mockStockMovements,
  persist: persistDemoState
};
