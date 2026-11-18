-- Fixture for the upgrade-path check: loaded into a throwaway DB migrated to the PRE-PROGRAMME schema (bdc8377).
-- org 1 (the clinic every migration creates) becomes a non-dental clinic in use; org 2 is dental; org 3 is an untouched "My Clinic"
-- (NOT the only organization, so by PLAN 4 rule 1 it is not a placeholder; the single-organization placeholder is checked on a second DB).
SET @now = NOW();
UPDATE organizations SET name = 'Physician Care Clinic' WHERE id = 1;
INSERT INTO organizations (id, name, max_branches, is_active, grace_days, created_at, updated_at) VALUES (2, 'Smile Dental', 1000, 1, 7, @now, @now), (3, 'My Clinic', 1000, 1, 7, @now, @now);
INSERT INTO branches (id, name, code, is_active, organization_id, show_on_website, slug, created_at, updated_at) VALUES
 (2, 'Smile Main', 'SML', 1, 2, 1, 'smile-main', @now, @now), (3, 'Main Branch', 'MAIN3', 1, 3, 1, 'main-branch-3', @now, @now);
-- the pre-programme code seeded the default category as "Dental materials": put that label back for the fixture
UPDATE expense_categories SET name = 'Dental materials', slug = 'dental-materials' WHERE organization_id = 1 AND slug = 'clinical-supplies-not-tracked-in-stock';
INSERT INTO expense_categories (organization_id, name, slug, is_default, is_active, created_at, updated_at) VALUES
 (2, 'Dental materials', 'dental-materials', 1, 1, @now, @now),
 (3, 'Dental materials', 'dental-materials', 0, 1, @now, @now),   -- a clinic's own (not default) category with the same label: must NOT be renamed
 (2, 'Rent', 'rent', 1, 1, @now, @now);
INSERT INTO users (id, name, email, password, organization_id, is_super_admin, locale, created_at, updated_at) VALUES
 (1, 'Admin One', 'one@gate.test', 'x', 1, 0, 'ta', @now, @now),
 (2, 'Admin Two', 'two@gate.test', 'x', 2, 0, 'hi', @now, @now),
 (3, 'Admin Three', 'three@gate.test', 'x', 1, 0, NULL, @now, @now);
INSERT INTO patients (id, organization_id, branch_id, uhid, name, gender, phone, created_at, updated_at) VALUES
 (1, 1, 1, 'P-1', 'Asha', 'female', '9000000001', @now, @now), (2, 1, 1, 'P-2', 'Ravi', 'male', '9000000002', @now, @now),
 (3, 1, 1, 'P-3', 'Meena', 'female', '9000000003', @now, @now), (4, 2, 2, 'P-4', 'Dent', 'male', '9000000004', @now, @now);
INSERT INTO patient_accounts (id, organization_id, patient_id, password, locale, created_at, updated_at) VALUES (1, 1, 1, 'x', 'ta', @now, @now);
INSERT INTO invoices (id, organization_id, branch_id, invoice_number, patient_id, invoice_date, subtotal, grand_total, status, created_at, updated_at) VALUES
 (1, 1, 1, 'INV-1', 1, CURDATE(), 500.00, 500.00, 'issued', @now, @now), (2, 1, 1, 'INV-2', 2, CURDATE(), 750.50, 750.50, 'issued', @now, @now);
INSERT INTO doctors (id, organization_id, name, specialization, created_at, updated_at) VALUES (1, 1, 'Dr. Rao', 'Physician', @now, @now);
INSERT INTO dental_findings (id, organization_id, branch_id, patient_id, tooth, `condition`, recorded_on, created_at, updated_at) VALUES (1, 2, 2, 4, '16', 'caries', CURDATE(), @now, @now);
INSERT INTO expenses (id, organization_id, branch_id, expense_category_id, expense_date, amount, payment_method, created_at, updated_at)
 SELECT 1, 1, 1, id, CURDATE(), 1200.00, 'cash', @now, @now FROM expense_categories WHERE organization_id = 1 AND slug = 'dental-materials';
INSERT INTO settings (organization_id, `key`, value, created_at, updated_at) VALUES
 (1, 'site_theme', '{"preset":"clinical","accent":"#0E4D55","tone":"warm"}', @now, @now),
 (1, 'site_theme_history', '[{"accent":"#111111"}]', @now, @now),
 (2, 'site_theme', '{"preset":"x","accent":"red"}', @now, @now);
