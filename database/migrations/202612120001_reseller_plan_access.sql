-- دسترسی انتخابی ریسلرها به پلن‌های ساخته‌شده توسط ادمین
-- این فایل را یک‌بار روی دیتابیس radius_panel اجرا کنید.
CREATE TABLE IF NOT EXISTS reseller_plan_access (
    reseller_id INT NOT NULL,
    plan_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reseller_id, plan_id),
    KEY idx_reseller_plan_access_plan (plan_id),
    CONSTRAINT fk_reseller_plan_access_reseller FOREIGN KEY (reseller_id) REFERENCES panel_users(id) ON DELETE CASCADE,
    CONSTRAINT fk_reseller_plan_access_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB;