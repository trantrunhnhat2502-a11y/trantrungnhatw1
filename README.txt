WEBSITE VUON XANH - PHP + MYSQL
PHIEN BAN: TAI KHOAN KHACH HANG, COD/QR, PHI VAN CHUYEN, HIEN THI 10 SAN PHAM

1. SAO LUU TRUOC KHI CAP NHAT
- Sao luu thu muc website dang chay.
- Trong phpMyAdmin, Export database ma config.php dang su dung (mac dinh caycanh_store).
- Khong xoa database cu va khong import database.sql de ghi de du lieu dang co.

2. CHEP MA NGUON
- Giai nen ZIP. Ben trong co thu muc caycanh_store.
- Chep NOI DUNG ben trong thu muc caycanh_store vao thu muc website hien tai va cho phep ghi de.
- Khong tao them mot tang caycanh_store/caycanh_store.

3. CAP NHAT DATABASE
- Bat Apache va MySQL trong XAMPP.
- Mo setup.php trong thu muc website bang trinh duyet.
- Setup tao bang customers neu chua co va bo sung cac cot customer_id, subtotal, shipping_fee cho orders neu con thieu.
- Setup giu lai san pham va don hang cu; neu san pham trung ten, khong tao ban ghi trung.
- Tren hosting, tao database trong control panel, sua DB_HOST/DB_NAME/DB_USER/DB_PASS trong config.php, sau do chay setup.php. Setup tu tao cac bang va nap catalog mau trong database da duoc cap. Khong can import database.sql cho cai dat moi.
- Neu chuyen du lieu cu tu XAMPP, Export database caycanh_store tu phpMyAdmin, chon database dich tren hosting roi Import ban sao luu SQL; sau do chay setup.php de bo sung bang/cot moi.
- Sau khi cap nhat thanh cong, xoa hoac doi ten setup.php de tranh nguoi khac chay lai.

4. TRANG WEB VA QUAN TRI
- Trang chu: mo thu muc website tren localhost hoac ten mien cua hosting.
- Cong Admin rieng: /quantri-vuonxanh/
- Tai khoan Admin mac dinh chi duoc tao neu chua ton tai: admin / Admin@123. Doi mat khau sau khi dang nhap.

5. DANH MUC VA SAN PHAM MAU
- Tong cong 130 san pham mau: 20 cay phong thuy, 15 cay van phong, 20 cay trong nha, 10 cay de ban, 15 cay noi that, 15 cay ngoai troi, 20 chau, 10 phu kien, 5 dat va phan bon.
- Trang cua hang hien 10 san pham ban dau; bam TAI THEM SAN PHAM de mo them 10 san pham moi lan.
- Admin co the loc theo danh muc va tim nhanh ten/mo ta.
- Mot so anh mau co the duoc dung lai; nen thay bang anh san pham thuc te truoc khi kinh doanh.

6. TAI KHOAN KHACH HANG
- Khach co the xem san pham va them vao gio khong can dang nhap.
- Khi bam Tien hanh thanh toan, website yeu cau dang nhap hoac dang ky.
- Dang ky gom ho ten, so dien thoai, mat khau, nhap lai mat khau va dia chi.
- Dang nhap bang so dien thoai + mat khau. So dien thoai la dinh danh tai khoan va phai duy nhat.
- Mat khau duoc luu bang password_hash(), khong luu dang ro.
- Khong can nhap ma cookie. PHP tu quan ly session cookie; cau hinh HttpOnly, SameSite=Lax va Secure khi truy cap HTTPS.
- Phien ban nay chua co OTP SMS/xac minh so dien thoai va chua co gioi han so lan dang nhap; can bo sung truoc khi kinh doanh that.

7. PHI VAN CHUYEN VA THANH TOAN
- Phi van chuyen mac dinh la 30.000 VND/don, khai bao trong STORE_SHIPPING_FEE tai config.php; co the sua theo chinh sach cua cua hang.
- Tong thanh toan = tien hang + phi van chuyen. Hai khoan duoc luu rieng trong orders.subtotal va orders.shipping_fee.
- Chi co hai phuong thuc dat don moi: COD va chuyen khoan qua ma QR.
- QR la ma tinh. Khach nhap dung tong tien va ma don; Admin doi chieu tien thuc nhan truoc khi xac nhan thanh toan.
- Chua tich hop callback thanh toan tu dong tu ngan hang/MoMo/VNPay.

8. LUU Y BAO MAT VA VAN HANH
- Database mac dinh tren XAMPP: caycanh_store; DB_USER=root, DB_PASS rong. Sua config.php theo thong tin MySQL cua moi truong.
- Khi len hosting, dung hostname/database/username/password do nha cung cap cap; khong dung 127.0.0.1/root neu hosting yeu cau thong tin rieng.
- Bat HTTPS, doi mat khau Admin mac dinh, xoa setup.php, sao luu database dinh ky.
- Du lieu ho ten/dien thoai/dia chi hien chua ma hoa AES o cap ung dung; bao cao co de xuat AES-GCM va quan ly khoa an toan.


9. LICH SU MAT HANG DA MUA / THUE
- Khi khach dang nhap, menu hien muc "Mat hang da mua/thue".
- Trang customer_orders.php chi truy van orders.customer_id theo ID dang nhap; khach khong the xem don cua tai khoan khac bang cach sua URL.
- Hien thi san pham trong tung don, loai mua/thue, so luong, so ngay thue, tien hang, phi van chuyen, tong tien, phuong thuc/trang thai thanh toan, trang thai don, du kien giao/nhan, thong bao cua cua hang va toi da 5 cap nhat gan nhat.
- Trang gioi han 100 don gan nhat de tranh tai qua nhieu du lieu.
- Don hang moi duoc tao khi khach dang nhap se tu dong gan customer_id. Don cu chua lien ket tai khoan van co the tra cuu bang ma don va so dien thoai; khong tu dong gan don cu chi dua tren so dien thoai.
