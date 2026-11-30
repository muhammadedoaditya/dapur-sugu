--
-- PostgreSQL database dump
--

\restrict sizPPFiUURbohrcnsrMNwaDH8ldtr97BXkgmD2Tb0TsYMOL6GupkcO2wYsYXdlt

-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

-- Started on 2026-11-30 22:04:42

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- TOC entry 226 (class 1259 OID 16979)
-- Name: detail_pesanan; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.detail_pesanan (
    id_pesanan character(6) NOT NULL,
    no_item smallint NOT NULL,
    jumlah integer NOT NULL,
    harga_satuan numeric(12,2) NOT NULL,
    subtotal numeric(12,2) NOT NULL,
    id_menu character(5) NOT NULL,
    CONSTRAINT detail_pesanan_harga_satuan_check CHECK ((harga_satuan > (0)::numeric)),
    CONSTRAINT detail_pesanan_jumlah_check CHECK ((jumlah > 0)),
    CONSTRAINT detail_pesanan_no_item_check CHECK ((no_item > 0)),
    CONSTRAINT detail_pesanan_subtotal_check CHECK ((subtotal >= (0)::numeric))
);


ALTER TABLE public.detail_pesanan OWNER TO postgres;

--
-- TOC entry 222 (class 1259 OID 16899)
-- Name: member; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.member (
    id_pelanggan character(6) NOT NULL,
    kode_member character(8) NOT NULL,
    tanggal_daftar date DEFAULT CURRENT_DATE NOT NULL,
    poin_loyalitas integer DEFAULT 0 NOT NULL,
    persen_diskon numeric(5,2) DEFAULT 5.00 NOT NULL,
    CONSTRAINT member_persen_diskon_check CHECK (((persen_diskon >= (0)::numeric) AND (persen_diskon <= (100)::numeric))),
    CONSTRAINT member_poin_loyalitas_check CHECK ((poin_loyalitas >= 0))
);


ALTER TABLE public.member OWNER TO postgres;

--
-- TOC entry 221 (class 1259 OID 16886)
-- Name: menu; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.menu (
    id_menu character(5) NOT NULL,
    nama_menu character varying(100) NOT NULL,
    kategori character varying(30) NOT NULL,
    harga numeric(12,2) NOT NULL,
    CONSTRAINT menu_harga_check CHECK ((harga > (0)::numeric)),
    CONSTRAINT menu_kategori_check CHECK (((kategori)::text = ANY ((ARRAY['Prasmanan'::character varying, 'Nasi Box'::character varying, 'Snack'::character varying, 'Minuman'::character varying, 'Dessert'::character varying])::text[])))
);


ALTER TABLE public.menu OWNER TO postgres;

--
-- TOC entry 219 (class 1259 OID 16853)
-- Name: pelanggan; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.pelanggan (
    id_pelanggan character(6) NOT NULL,
    nama_pelanggan character varying(100) NOT NULL,
    no_telepon character varying(15) NOT NULL,
    alamat text NOT NULL,
    status_member character varying(15) DEFAULT 'Non_Member'::character varying NOT NULL,
    CONSTRAINT pelanggan_status_member_check CHECK (((status_member)::text = ANY ((ARRAY['Member'::character varying, 'Non_Member'::character varying])::text[])))
);


ALTER TABLE public.pelanggan OWNER TO postgres;

--
-- TOC entry 223 (class 1259 OID 16921)
-- Name: pelanggan_umum; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.pelanggan_umum (
    id_pelanggan character(6) NOT NULL,
    sumber_informasi character varying(50)
);


ALTER TABLE public.pelanggan_umum OWNER TO postgres;

--
-- TOC entry 227 (class 1259 OID 17004)
-- Name: pemasukan; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.pemasukan (
    id_transaksi character(6) NOT NULL,
    status_pelunasan character varying(15) NOT NULL,
    id_pesanan character(6) NOT NULL,
    CONSTRAINT pemasukan_status_pelunasan_check CHECK (((status_pelunasan)::text = ANY ((ARRAY['DP'::character varying, 'Lunas'::character varying])::text[])))
);


ALTER TABLE public.pemasukan OWNER TO postgres;

--
-- TOC entry 228 (class 1259 OID 17025)
-- Name: pengeluaran; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.pengeluaran (
    id_transaksi character(6) NOT NULL,
    kategori_pengeluaran character varying(40) NOT NULL,
    keterangan_pembelian text NOT NULL,
    CONSTRAINT pengeluaran_kategori_pengeluaran_check CHECK (((kategori_pengeluaran)::text = ANY ((ARRAY['Bahan Baku'::character varying, 'Kemasan'::character varying, 'Transportasi'::character varying, 'Utilitas'::character varying, 'Lainnya'::character varying])::text[])))
);


ALTER TABLE public.pengeluaran OWNER TO postgres;

--
-- TOC entry 229 (class 1259 OID 17041)
-- Name: pengiriman; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.pengiriman (
    id_pengiriman character(6) NOT NULL,
    waktu_keberangkatan timestamp without time zone,
    status_pengiriman character varying(25) DEFAULT 'Menunggu'::character varying NOT NULL,
    id_pesanan character(6) NOT NULL,
    id_staff character(5) NOT NULL,
    CONSTRAINT pengiriman_status_pengiriman_check CHECK (((status_pengiriman)::text = ANY ((ARRAY['Menunggu'::character varying, 'Dalam Perjalanan'::character varying, 'Tersampaikan'::character varying])::text[])))
);


ALTER TABLE public.pengiriman OWNER TO postgres;

--
-- TOC entry 224 (class 1259 OID 16932)
-- Name: pesanan; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.pesanan (
    id_pesanan character(6) NOT NULL,
    tanggal_pesan date DEFAULT CURRENT_DATE NOT NULL,
    tanggal_kirim timestamp without time zone NOT NULL,
    status_pesanan character varying(20) DEFAULT 'Pending'::character varying NOT NULL,
    total_harga numeric(12,2) DEFAULT 0 NOT NULL,
    catatan_khusus text,
    id_pelanggan character(6) NOT NULL,
    id_staff character(5) NOT NULL,
    CONSTRAINT pesanan_status_pesanan_check CHECK (((status_pesanan)::text = ANY ((ARRAY['Pending'::character varying, 'Diproses'::character varying, 'Dikirim'::character varying, 'Selesai'::character varying, 'Batal'::character varying])::text[]))),
    CONSTRAINT pesanan_total_harga_check CHECK ((total_harga >= (0)::numeric))
);


ALTER TABLE public.pesanan OWNER TO postgres;

--
-- TOC entry 220 (class 1259 OID 16869)
-- Name: staff; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.staff (
    id_staff character(5) NOT NULL,
    nama_staff character varying(100) NOT NULL,
    peran character varying(20) NOT NULL,
    no_telepon character varying(15) NOT NULL,
    id_pengelola character(5),
    CONSTRAINT staff_peran_check CHECK (((peran)::text = ANY ((ARRAY['Pengelola'::character varying, 'Pegawai'::character varying])::text[])))
);


ALTER TABLE public.staff OWNER TO postgres;

--
-- TOC entry 225 (class 1259 OID 16961)
-- Name: transaksi_keuangan; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.transaksi_keuangan (
    id_transaksi character(6) NOT NULL,
    tanggal_transaksi timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    jumlah_nominal numeric(12,2) NOT NULL,
    metode_pembayaran character varying(30) NOT NULL,
    id_staff character(5) NOT NULL,
    CONSTRAINT transaksi_keuangan_jumlah_nominal_check CHECK ((jumlah_nominal > (0)::numeric)),
    CONSTRAINT transaksi_keuangan_metode_pembayaran_check CHECK (((metode_pembayaran)::text = ANY ((ARRAY['Transfer Bank'::character varying, 'E-Wallet'::character varying, 'Tunai'::character varying, 'QRIS'::character varying])::text[])))
);


ALTER TABLE public.transaksi_keuangan OWNER TO postgres;

--
-- TOC entry 5129 (class 0 OID 16979)
-- Dependencies: 226
-- Data for Name: detail_pesanan; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.detail_pesanan (id_pesanan, no_item, jumlah, harga_satuan, subtotal, id_menu) FROM stdin;
PSN001	1	50	28000.00	1400000.00	MN001
PSN001	2	50	5000.00	250000.00	MN004
PSN002	1	100	55000.00	5500000.00	MN002
PSN002	2	100	8000.00	800000.00	MN005
PSN003	1	40	35000.00	1400000.00	MN006
PSN003	2	40	15000.00	600000.00	MN003
PSN004	1	30	28000.00	840000.00	MN001
PSN004	2	30	8000.00	240000.00	MN005
PSN005	1	60	15000.00	900000.00	MN003
PSN006	1	25	35000.00	875000.00	MN006
\.


--
-- TOC entry 5125 (class 0 OID 16899)
-- Dependencies: 222
-- Data for Name: member; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.member (id_pelanggan, kode_member, tanggal_daftar, poin_loyalitas, persen_diskon) FROM stdin;
PLG001	MBR00001	2026-01-15	150	10.00
PLG002	MBR00002	2026-02-10	80	5.00
PLG003	MBR00003	2026-03-05	120	7.50
PLG004	MBR00004	2026-04-20	50	5.00
PLG005	MBR00005	2026-05-12	200	10.00
\.


--
-- TOC entry 5124 (class 0 OID 16886)
-- Dependencies: 221
-- Data for Name: menu; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.menu (id_menu, nama_menu, kategori, harga) FROM stdin;
MN001	Nasi Box Ayam Bakar Madu	Nasi Box	28000.00
MN002	Paket Prasmanan Nusantara	Prasmanan	55000.00
MN003	Snack Box Tradisional 3 Kue	Snack	15000.00
MN004	Es Teh Manis Kemasan Cup	Minuman	5000.00
MN005	Puding Cokelat Vla Vanilla	Dessert	8000.00
MN006	Nasi Box Rendang Daging	Nasi Box	35000.00
\.


--
-- TOC entry 5122 (class 0 OID 16853)
-- Dependencies: 219
-- Data for Name: pelanggan; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.pelanggan (id_pelanggan, nama_pelanggan, no_telepon, alamat, status_member) FROM stdin;
PLG001	Putri Khairunisa	081234567890	Jl. Pajajaran No. 12, Bogor	Member
PLG002	Hendra Erlangga	081234567891	Jl. Melawai Raya No. 45, Jakarta Selatan	Member
PLG003	Nadia Larasati	081234567892	Jl. Dramaga Cantik Blok B4, Bogor	Member
PLG004	Rizky Ramadhan	081234567893	Jl. Ahmad Yani No. 88, Bogor	Member
PLG005	Aulia Rahmawati	081234567894	Jl. Margonda Raya No. 102, Depok	Member
PLG006	Fajar Nugroho	081234567895	Jl. Baru Sholeh Iskandar No. 21, Bogor	Non_Member
PLG007	Citra Dewi	081234567896	Jl. Sudirman No. 19, Bogor	Non_Member
PLG008	Bagas Saputra	081234567897	Perumahan Yasmin Sektor 6 No. 14, Bogor	Non_Member
PLG009	Intan Permata	081234567898	Jl. Raya Tajur No. 77, Bogor	Non_Member
PLG010	Deni Kurniawan	081234567899	Jl. Cibinong City No. 5, Kab. Bogor	Non_Member
\.


--
-- TOC entry 5126 (class 0 OID 16921)
-- Dependencies: 223
-- Data for Name: pelanggan_umum; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.pelanggan_umum (id_pelanggan, sumber_informasi) FROM stdin;
PLG006	Instagram
PLG007	Rekomendasi Teman
PLG008	WhatsApp Broadcast
PLG009	Google Maps
PLG010	Brosur Acara
\.


--
-- TOC entry 5130 (class 0 OID 17004)
-- Dependencies: 227
-- Data for Name: pemasukan; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.pemasukan (id_transaksi, status_pelunasan, id_pesanan) FROM stdin;
TRX001	Lunas	PSN001
TRX002	Lunas	PSN002
TRX003	Lunas	PSN003
TRX004	DP	PSN004
TRX005	DP	PSN005
\.


--
-- TOC entry 5131 (class 0 OID 17025)
-- Dependencies: 228
-- Data for Name: pengeluaran; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.pengeluaran (id_transaksi, kategori_pengeluaran, keterangan_pembelian) FROM stdin;
TRX006	Bahan Baku	Pembelian ayam segar, daging sapi rendang, beras, dan bumbu dapur
TRX007	Kemasan	Pembelian 250 pcs lunch box kraft, sendok kemasan, dan cup minuman
TRX008	Transportasi	Biaya BBM dan tol kendaraan operasional pengiriman katering
TRX009	Utilitas	Pembelian 2 tabung gas LPG 12 kg dan token listrik dapur
TRX010	Lainnya	Biaya cetak stiker label kemasan Dapur Sugu dan sarung tangan higienis
\.


--
-- TOC entry 5132 (class 0 OID 17041)
-- Dependencies: 229
-- Data for Name: pengiriman; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.pengiriman (id_pengiriman, waktu_keberangkatan, status_pengiriman, id_pesanan, id_staff) FROM stdin;
KRM001	2026-11-10 10:30:00	Tersampaikan	PSN001	STF03
KRM002	2026-11-12 09:00:00	Tersampaikan	PSN002	STF04
KRM003	2026-11-15 11:15:00	Dalam Perjalanan	PSN003	STF05
KRM004	\N	Menunggu	PSN004	STF03
KRM006	2026-11-20 11:30:00	Tersampaikan	PSN006	STF04
KRM005	2026-11-30 19:57:12	Tersampaikan	PSN005	STF04
\.


--
-- TOC entry 5127 (class 0 OID 16932)
-- Dependencies: 224
-- Data for Name: pesanan; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.pesanan (id_pesanan, tanggal_pesan, tanggal_kirim, status_pesanan, total_harga, catatan_khusus, id_pelanggan, id_staff) FROM stdin;
PSN003	2026-11-10	2026-11-15 12:00:00	Dikirim	2000000.00	Antar ke lobi gedung utama	PLG006	STF02
PSN005	2026-11-13	2026-11-18 08:30:00	Selesai	900000.00	Kue tidak terlalu manis	PLG007	STF01
PSN001	2026-11-05	2026-11-10 11:30:00	Selesai	1485000.00	Sambal dipisah untuk seluruh box	PLG001	STF01
PSN002	2026-11-07	2026-11-12 10:00:00	Selesai	5985000.00	Siapkan peralatan pemanas prasmanan	PLG002	STF01
PSN004	2026-11-12	2026-11-17 11:00:00	Diproses	972000.00	Tambahkan kartu ucapan acara rapat	PLG001	STF02
PSN006	2026-11-15	2026-11-20 12:00:00	Selesai	809375.00	Menunggu konfirmasi jumlah porsi final	PLG003	STF02
\.


--
-- TOC entry 5123 (class 0 OID 16869)
-- Dependencies: 220
-- Data for Name: staff; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.staff (id_staff, nama_staff, peran, no_telepon, id_pengelola) FROM stdin;
STF01	Rina Kartika	Pengelola	081210000001	\N
STF02	Budi Santoso	Pengelola	081210000002	\N
STF03	Dimas Pratama	Pegawai	081210000003	STF01
STF04	Siti Aminah	Pegawai	081210000004	STF01
STF05	Agus Setiawan	Pegawai	081210000005	STF02
\.


--
-- TOC entry 5128 (class 0 OID 16961)
-- Dependencies: 225
-- Data for Name: transaksi_keuangan; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.transaksi_keuangan (id_transaksi, tanggal_transaksi, jumlah_nominal, metode_pembayaran, id_staff) FROM stdin;
TRX004	2026-11-12 10:15:00	540000.00	E-Wallet	STF02
TRX005	2026-11-13 13:50:00	450000.00	Tunai	STF01
TRX006	2026-11-08 08:30:00	1850000.00	Transfer Bank	STF01
TRX007	2026-11-09 14:00:00	420000.00	QRIS	STF02
TRX008	2026-11-10 13:15:00	150000.00	Tunai	STF01
TRX009	2026-11-11 16:45:00	350000.00	E-Wallet	STF02
TRX010	2026-11-13 10:20:00	200000.00	Tunai	STF01
TRX001	2026-11-05 14:20:00	1485000.00	Transfer Bank	STF01
TRX002	2026-11-07 16:05:00	5985000.00	Transfer Bank	STF01
TRX003	2026-11-10 15:40:00	2000000.00	QRIS	STF02
\.


--
-- TOC entry 4948 (class 2606 OID 16993)
-- Name: detail_pesanan detail_pesanan_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.detail_pesanan
    ADD CONSTRAINT detail_pesanan_pkey PRIMARY KEY (id_pesanan, no_item);


--
-- TOC entry 4934 (class 2606 OID 16915)
-- Name: member member_kode_member_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.member
    ADD CONSTRAINT member_kode_member_key UNIQUE (kode_member);


--
-- TOC entry 4936 (class 2606 OID 16913)
-- Name: member member_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.member
    ADD CONSTRAINT member_pkey PRIMARY KEY (id_pelanggan);


--
-- TOC entry 4930 (class 2606 OID 16898)
-- Name: menu menu_nama_menu_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.menu
    ADD CONSTRAINT menu_nama_menu_key UNIQUE (nama_menu);


--
-- TOC entry 4932 (class 2606 OID 16896)
-- Name: menu menu_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.menu
    ADD CONSTRAINT menu_pkey PRIMARY KEY (id_menu);


--
-- TOC entry 4922 (class 2606 OID 16868)
-- Name: pelanggan pelanggan_no_telepon_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pelanggan
    ADD CONSTRAINT pelanggan_no_telepon_key UNIQUE (no_telepon);


--
-- TOC entry 4924 (class 2606 OID 16866)
-- Name: pelanggan pelanggan_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pelanggan
    ADD CONSTRAINT pelanggan_pkey PRIMARY KEY (id_pelanggan);


--
-- TOC entry 4938 (class 2606 OID 16926)
-- Name: pelanggan_umum pelanggan_umum_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pelanggan_umum
    ADD CONSTRAINT pelanggan_umum_pkey PRIMARY KEY (id_pelanggan);


--
-- TOC entry 4951 (class 2606 OID 17014)
-- Name: pemasukan pemasukan_id_pesanan_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pemasukan
    ADD CONSTRAINT pemasukan_id_pesanan_key UNIQUE (id_pesanan);


--
-- TOC entry 4953 (class 2606 OID 17012)
-- Name: pemasukan pemasukan_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pemasukan
    ADD CONSTRAINT pemasukan_pkey PRIMARY KEY (id_transaksi);


--
-- TOC entry 4955 (class 2606 OID 17035)
-- Name: pengeluaran pengeluaran_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pengeluaran
    ADD CONSTRAINT pengeluaran_pkey PRIMARY KEY (id_transaksi);


--
-- TOC entry 4959 (class 2606 OID 17053)
-- Name: pengiriman pengiriman_id_pesanan_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pengiriman
    ADD CONSTRAINT pengiriman_id_pesanan_key UNIQUE (id_pesanan);


--
-- TOC entry 4961 (class 2606 OID 17051)
-- Name: pengiriman pengiriman_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pengiriman
    ADD CONSTRAINT pengiriman_pkey PRIMARY KEY (id_pengiriman);


--
-- TOC entry 4943 (class 2606 OID 16950)
-- Name: pesanan pesanan_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pesanan
    ADD CONSTRAINT pesanan_pkey PRIMARY KEY (id_pesanan);


--
-- TOC entry 4926 (class 2606 OID 16880)
-- Name: staff staff_no_telepon_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.staff
    ADD CONSTRAINT staff_no_telepon_key UNIQUE (no_telepon);


--
-- TOC entry 4928 (class 2606 OID 16878)
-- Name: staff staff_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.staff
    ADD CONSTRAINT staff_pkey PRIMARY KEY (id_staff);


--
-- TOC entry 4946 (class 2606 OID 16973)
-- Name: transaksi_keuangan transaksi_keuangan_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transaksi_keuangan
    ADD CONSTRAINT transaksi_keuangan_pkey PRIMARY KEY (id_transaksi);


--
-- TOC entry 4949 (class 1259 OID 17067)
-- Name: idx_detail_menu; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_detail_menu ON public.detail_pesanan USING btree (id_menu);


--
-- TOC entry 4956 (class 1259 OID 17070)
-- Name: idx_pengiriman_staff; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_pengiriman_staff ON public.pengiriman USING btree (id_staff);


--
-- TOC entry 4957 (class 1259 OID 17069)
-- Name: idx_pengiriman_status; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_pengiriman_status ON public.pengiriman USING btree (status_pengiriman);


--
-- TOC entry 4939 (class 1259 OID 17064)
-- Name: idx_pesanan_pelanggan; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_pesanan_pelanggan ON public.pesanan USING btree (id_pelanggan);


--
-- TOC entry 4940 (class 1259 OID 17066)
-- Name: idx_pesanan_status; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_pesanan_status ON public.pesanan USING btree (status_pesanan);


--
-- TOC entry 4941 (class 1259 OID 17065)
-- Name: idx_pesanan_tanggal_kirim; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_pesanan_tanggal_kirim ON public.pesanan USING btree (tanggal_kirim);


--
-- TOC entry 4944 (class 1259 OID 17068)
-- Name: idx_transaksi_tanggal; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_transaksi_tanggal ON public.transaksi_keuangan USING btree (tanggal_transaksi);


--
-- TOC entry 4968 (class 2606 OID 16999)
-- Name: detail_pesanan fk_detail_menu; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.detail_pesanan
    ADD CONSTRAINT fk_detail_menu FOREIGN KEY (id_menu) REFERENCES public.menu(id_menu) ON UPDATE CASCADE ON DELETE RESTRICT;


--
-- TOC entry 4969 (class 2606 OID 16994)
-- Name: detail_pesanan fk_detail_pesanan; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.detail_pesanan
    ADD CONSTRAINT fk_detail_pesanan FOREIGN KEY (id_pesanan) REFERENCES public.pesanan(id_pesanan) ON UPDATE CASCADE ON DELETE CASCADE;


--
-- TOC entry 4963 (class 2606 OID 16916)
-- Name: member fk_member_pelanggan; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.member
    ADD CONSTRAINT fk_member_pelanggan FOREIGN KEY (id_pelanggan) REFERENCES public.pelanggan(id_pelanggan) ON UPDATE CASCADE ON DELETE CASCADE;


--
-- TOC entry 4970 (class 2606 OID 17020)
-- Name: pemasukan fk_pemasukan_pesanan; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pemasukan
    ADD CONSTRAINT fk_pemasukan_pesanan FOREIGN KEY (id_pesanan) REFERENCES public.pesanan(id_pesanan) ON UPDATE CASCADE ON DELETE RESTRICT;


--
-- TOC entry 4971 (class 2606 OID 17015)
-- Name: pemasukan fk_pemasukan_transaksi; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pemasukan
    ADD CONSTRAINT fk_pemasukan_transaksi FOREIGN KEY (id_transaksi) REFERENCES public.transaksi_keuangan(id_transaksi) ON UPDATE CASCADE ON DELETE CASCADE;


--
-- TOC entry 4972 (class 2606 OID 17036)
-- Name: pengeluaran fk_pengeluaran_transaksi; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pengeluaran
    ADD CONSTRAINT fk_pengeluaran_transaksi FOREIGN KEY (id_transaksi) REFERENCES public.transaksi_keuangan(id_transaksi) ON UPDATE CASCADE ON DELETE CASCADE;


--
-- TOC entry 4973 (class 2606 OID 17054)
-- Name: pengiriman fk_pengiriman_pesanan; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pengiriman
    ADD CONSTRAINT fk_pengiriman_pesanan FOREIGN KEY (id_pesanan) REFERENCES public.pesanan(id_pesanan) ON UPDATE CASCADE ON DELETE RESTRICT;


--
-- TOC entry 4974 (class 2606 OID 17059)
-- Name: pengiriman fk_pengiriman_staff; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pengiriman
    ADD CONSTRAINT fk_pengiriman_staff FOREIGN KEY (id_staff) REFERENCES public.staff(id_staff) ON UPDATE CASCADE ON DELETE RESTRICT;


--
-- TOC entry 4965 (class 2606 OID 16951)
-- Name: pesanan fk_pesanan_pelanggan; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pesanan
    ADD CONSTRAINT fk_pesanan_pelanggan FOREIGN KEY (id_pelanggan) REFERENCES public.pelanggan(id_pelanggan) ON UPDATE CASCADE ON DELETE RESTRICT;


--
-- TOC entry 4966 (class 2606 OID 16956)
-- Name: pesanan fk_pesanan_staff; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pesanan
    ADD CONSTRAINT fk_pesanan_staff FOREIGN KEY (id_staff) REFERENCES public.staff(id_staff) ON UPDATE CASCADE ON DELETE RESTRICT;


--
-- TOC entry 4962 (class 2606 OID 16881)
-- Name: staff fk_staff_pengelola; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.staff
    ADD CONSTRAINT fk_staff_pengelola FOREIGN KEY (id_pengelola) REFERENCES public.staff(id_staff) ON UPDATE CASCADE ON DELETE SET NULL;


--
-- TOC entry 4967 (class 2606 OID 16974)
-- Name: transaksi_keuangan fk_transaksi_staff; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transaksi_keuangan
    ADD CONSTRAINT fk_transaksi_staff FOREIGN KEY (id_staff) REFERENCES public.staff(id_staff) ON UPDATE CASCADE ON DELETE RESTRICT;


--
-- TOC entry 4964 (class 2606 OID 16927)
-- Name: pelanggan_umum fk_umum_pelanggan; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.pelanggan_umum
    ADD CONSTRAINT fk_umum_pelanggan FOREIGN KEY (id_pelanggan) REFERENCES public.pelanggan(id_pelanggan) ON UPDATE CASCADE ON DELETE CASCADE;


-- Completed on 2026-11-30 22:04:42

--
-- PostgreSQL database dump complete
--

\unrestrict sizPPFiUURbohrcnsrMNwaDH8ldtr97BXkgmD2Tb0TsYMOL6GupkcO2wYsYXdlt

