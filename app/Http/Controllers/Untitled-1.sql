select * from cl_staff_tbl where application_id ='u65kRdOVpqi2qUm6farDZo6IzBngbN4YyXy3kk7q'


delete from ccl_forma_meta where application_id ='AAEA26000001';

delete from cl_staff_tbl where application_id ='AAEA26000001';

delete from cl_staff_tbl where application_id ='AAEA26000002';

select * from cl_staff_tbl where application_id ='AAEA26000001';

select * from cl_staff_tbl where application_id ='u65kRdOVpqi2qUm6farDZo6IzBngbN4YyXy3kk7q';


select * from mst_filepath_cl_tbl where appl_type ='N' and module_code ='QCD';

delete from mst_filepath_cl_tbl where appl_type ='N' and id ='34';

delete from cl_forma_lic where application_id = 'AAEA26000009';

select * from tnelb_workflow_a where application_id ='RAEA26000013' order by id desc limit 1;

select * from tnelb_workflow_a where application_id ='RAEA26000013' order by id desc limit 1;

update cl_staff_tbl set staff_status='D' where staff_cc_no='CB20261100001' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CB20261100002' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CB20261000003' and staff_flag='1';

----------02-12-2026---------------------------------

update cl_staff_tbl set staff_status='D' where staff_cc_no='CC20260900009' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CC20260900004' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CC20260800013' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CC20260800011' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CC20260800005' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CC20260700007' and staff_flag='1';



update cl_staff_tbl set staff_status='D' where staff_cc_no='CB20261100002' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CB20261100001' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CB20260900003' and staff_flag='1';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CB20261000001' and staff_flag='1';






1996-09-07

select * from tnelb_registers where mobile='9432197856';

DELETE FROM tnelb_workflow_a
WHERE id IN (
    SELECT id
    FROM tnelb_workflow_a
    WHERE application_id = 'AAEA26000009'
    and processed_by='President'
      
);

update ccl_forma_meta set application_status='F', processed_by='SE' where application_id ='RAEA26000013';

select * from ccl_forma_meta where application_id ='RAEA26000013';

select valid_to from cl_forma_lic where application_id='RAEA26000013';


select * from tnelb_addressproof_cl where 


select * from cl_forma_signs;

INSERT INTO cl_forma_signs (login_id, application_id, cert_name, form_code, name_of_authorised_to_sign, qualification_of_authorised_to_sign, designation_of_authorised_to_sign, specimen_sign, row_index, flag)
VALUES ('tnelb_1136', 'AEA26000003', ' ', '8', 'Varman', 'MCA', 'scientist', 'uploads/prod/EA/Alteration/SS/20261102_1915_tnelb_1121_L8_SS2.pdf', '', '1', '1' );


select application_id from cc_forms_cert where certificate_no='CC20260900009';


select valid_to,application_id from cc_forms_cert where certificate_no='CC20261200006' order by cc_id desc limit 1;

update cc_forms_cert set valid_to ='2026-12-31' where certificate_no='CC20261200006' order by cc_id desc limit 1;

UPDATE cc_forms_cert
SET valid_to = '2026-12-31'
WHERE cc_id = (
    SELECT cc_id
    FROM cc_forms_cert
    WHERE certificate_no = 'CC20261200006'
    ORDER BY cc_id DESC
    LIMIT 1
);

UPDATE cc_forms_cert
SET valid_to = '2030-12-02'
WHERE cc_id = (
    SELECT cc_id
    FROM cc_forms_cert
    WHERE certificate_no = 'CC20261200006'
    ORDER BY cc_id DESC
    LIMIT 1
);

UPDATE cl_staff_tbl
SET valid_to = '2030-12-02'
WHERE id = (
    SELECT cc_id
    FROM cl_staff_tbl
    WHERE staff_cc_no = 'CC20261200006'
    and staff_flag='1' and application_id='AEA26000024'
    ORDER BY id DESC
    LIMIT 1
);
select * from cl_staff_tbl  where staff_cc_no='CC20261200006' and staff_flag='1' and application_id='AEA26000024';

update cl_staff_tbl set staff_cc_validity_to='2026-12-30'  where staff_cc_no='CC20261200006' and staff_flag='1';


select * from cc_exp where application_id ='ASC261111264';


select * from ccl_forma_meta where application_id ='AEA26000005';


delete from ccl_forma_meta where application_id='RAEA26000001';

select * from cl_staff_tbl where application_id = 'RAEA26000001' and staff_flag='1' and staff_category ='OTHERS';


delete from tnelb_workflow_a where application_id = 'AEA26000003' order by id desc limit 2;

DELETE FROM tnelb_workflow_a
WHERE id IN (
    SELECT id
    FROM tnelb_workflow_a
    WHERE application_id = 'AEA26000003'
    ORDER BY id DESC
    LIMIT 2
);


select * from cl_staff_tbl where staff_cc_no='CB20261100005' and staff_flag='1' and staff_status='A';

select * from mst_fees_validity;

delete from cl_forma_signs order by id desc limit 1;
select * from ccl_forma_meta where application_id = 'AEA26000003';


update ccl_forma_meta SET  processed_by= 'SE' where application_id = 'AAEA26000001';

update ccl_forma_meta SET  application_status= 'P' where application_id = 'AAEA26000001';

delete from cl_forma_lic where application_id = 'AAEA26000009';

select * from ccl_forma_meta order by id desc limit 1;

select * from ccl


select * from cl_forma_signs where application_id ='AAEA26000003';

BEGIN;

DELETE FROM ccl_forma_meta
WHERE application_id IN (
    'RAEA26000001'
);

DELETE FROM mapping_digi_cls
WHERE application_id IN (
    'RAEA26000001'
);

DELETE FROM tnelb_addressproof_cl
WHERE application_id IN (
    'RAEA26000001'
);

DELETE FROM tnelb_banksolvency_a
WHERE application_id IN (
    'RAEA26000001'
);

DELETE FROM equipmentforma_tbls
WHERE application_id IN (
    'RAEA26000001'
);

DELETE FROM tnelb_cl_validitychecks
WHERE application_id IN (
    'RAEA26000001'
);

DELETE FROM cl_staff_tbl
WHERE application_id IN (
    'RAEA26000001'
 
);

DELETE FROM tnelb_temp_uploaded_documents
WHERE application_id IN (
    'RAEA26000001'
  
);

DELETE FROM cl_ownership_table
WHERE application_id IN (
    'RAEA26000001'
);

DELETE FROM cl_forma_signs
WHERE application_id IN (
    'RAEA26000001'
  
);

DELETE FROM cl_staff_detail_adminstore
WHERE application_id IN (
    'RAEA26000001'
  
);

DELETE FROM tnelb_equimentsuser_cl
WHERE application_id IN (
    'RAEA26000001'
 
);

COMMIT;

select * from cl_ownership_table where application_id='AEA26000008';

select * from ccl_forma_meta where application_id='DAEA26000002';

update ccl_forma_meta set application_status ='P', processed_by=NULL where application_id='DAEA26000002';

DELETE FROM tnelb_workflow_a
WHERE id IN (
    SELECT id
    FROM tnelb_workflow_a
    WHERE application_id = 'DAEA26000002'
    ORDER BY id ASC
    
);

Active QC -CC20260800013 - 2026-08-18  2026-08-18 - 2030-08-17 
CC20260900012


select * from payments where application_id ='AEA26000010';

select * from payment_transactions where application_id ='AEA26000010';

update cl_staff_tbl set staff_status = 'D' where staff_cc_no <> 'CC20260800013' and staff_status ='A';

select * from cl_staff_tbl where staff_cc_no='CC20260800013' and staff_status='A';
update cl_staff_tbl set staff_status = 'D' where staff_cc_no <> 'CC20260800013' and staff_status ='A';

select * from cl_ownership_table;

select * from ccl_forma_meta where application_id ='AAEA26000005';

delete * from ccl_forma_meta where application_id='RAEA26000009';

update ccl_forma_meta set application_status = ' ' and payment_status = 'draft' where application_id ='AAEA26000005';

select * from cl_staff_tbl where staff_status='A' and staff_category='QC';

select * from cl_forma_lic where application_id='RAEA26000005'; - LEA20261100005

delete from cl_forma_lic where application_id='DAEA26000004'; order by id asc limit 2
select valid_to, application_id from cl_forma_lic where application_id='DAEA26000004';
TRUNCATE TABLE
    ccl_forma_meta,
    mapping_digi_cls,
    tnelb_addressproof_cl,
    tnelb_banksolvency_a,
    equipmentforma_tbls,
    tnelb_cl_validitychecks,
    cl_staff_tbl,
    tnelb_temp_uploaded_documents,
    cl_ownership_table,
    cl_forma_signs,
    tnelb_addressproof_cl,  cl_staff_detail_adminstore, tnelb_equimentsuser_cl, cl_staff_detail_adminstore
RESTART IDENTITY RESTRICT;

select * from payments where application_id='RAEA26000002' order by id desc limit 1;

application_id = 'AAEA26000001' , 'AAEA26000002', 'AAEA26000003'


select * from mapping_digi_cls where application_id='DAEA26000002';

select * from ccl_forma_meta where application_id='AEA26000003';

update ccl_forma_meta set payment_status='paid' where application_id='AEA26000003';

update ccl_forma_meta set application_status='F', processed_by='A' where application_id='RAEA26000002';

select * from ccl_forma_meta where application_id='RAEA26000002';


-- Delete query----------commit----------

DELETE FROM ccl_forma_meta
WHERE id = (
    SELECT id
    FROM ccl_forma_meta
    WHERE application_id = 'RAEA26000003'
    ORDER BY id DESC
    LIMIT 1
);


DELETE FROM payments
WHERE id IN (
    SELECT id
    FROM payments
    WHERE application_id = 'AEA26000009'
   
);

select * from ccl_forma_meta where application_id='AEA26000009';


select * from cl_forma_lic where application_id ='AEA26000009';
count(*)
select * from cl_staff_tbl where application_id='RAEA26000002' and staff_cc_no='CC20260900009' and staff_category='QC';

update cl_staff_tbl set staff_flag='1' where application_id='RAEA26000002' and staff_cc_no='CC20260900009' and staff_category='QC';


delete from ccl_forma_meta where application_id='AAEA26000003';
DELETE FROM tnelb_workflow_a
WHERE id IN (
    SELECT id
    FROM tnelb_workflow_a
    WHERE application_id = 'RAEA26000002'
    ORDER BY id DESC
    LIMIT 4
);

delete from tnelb_workflow_a where application_id='RAEA26000002' order by id desc  limit 4;

select * from ccl_forma_meta where application_id='AAEA26000003';


delete from cl_ownership_table where application_id='AAEA26000003'

select * from cl_staff_tbl where application_id ='CC20260800012'; and staff_flag='1';


update cl_staff_tbl set staff_flag='1' where application_id ='AAEA26000005' and staff_cc_no ='CB20261100002';

update ccl_forma_meta set application_status ='A' where application_id ='AAEA26000005';
select * from ccl_forma_meta where application_id='AAEA26000005';

select * from cl_forma_signs whera application_id ='RAEA26000009'; 

SELECT COUNT(*)
FROM cl_forma_signs
WHERE application_id = 'RAEA26000009';

select COUNT(*) from cl_forma_signs where application_id ='RAEA26000009' and flag='1'; 


INSERT INTO cc_board_details
    (bm_no, bm_date, bm_member, bm_members, created_at, update_at)
VALUES

(151, '2015-03-20', 'President', 'S.Appavoo', NOW(), NOW()),
(151, '2015-03-20', 'secretary', 'P.Manohar', NOW(), NOW()),
(151, '2015-03-20', 'GM/HR/TANGEDCO', 'N.Sivanandham', NOW(), NOW()),
(151, '2015-03-20', 'SE/TANGEDCO/Ennore', 'R.Anandraj', NOW(), NOW()),
(151, '2015-03-20', 'DGM/NLC', 'M.Prabakar', NOW(), NOW()),
(151, '2015-03-20', 'DOTE/CPT HOD', 'P.Dhinakar', NOW(), NOW()),


(152, '2016-02-04', 'President', 'V.Jayavel', NOW(), NOW()),
(152, '2016-02-04', 'Secretary', 'P.Manohar', NOW(), NOW()),
(152, '2016-02-04', 'SE?TANGEDCO/Central', 'M.Shanthi', NOW(), NOW()),
(152, '2016-02-04', 'GM/HRM.TANGEDCO', 'Mageswari', NOW(), NOW()),
(152, '2016-02-04', 'SE/Ennore', 'R.Dhanasekar', NOW(), NOW()),
(152, '2016-02-04', 'DGM/NLC', 'M.Prabakar', NOW(), NOW()),
(152, '2016-02-04', 'SE/PWD', 'A.Jayalaskhmi', NOW(), NOW()),
(152, '2016-02-04', 'DOTE/CPT HOD', 'P.Dhinakar', NOW(), NOW()),
(152, '2016-02-04', 'SE/CEA', 'Mary francis', NOW(), NOW()),

(153, '2016-03-24', 'President', 'V.Jayavel', NOW(), NOW()),
(153, '2016-03-24', 'Secretary', 'P.Manohar', NOW(), NOW()),
(153, '2016-03-24', 'SE?TANGEDCO/Central', 'M.Shanthi', NOW(), NOW()),
(153, '2016-03-24', 'GM/HRM.TANGEDCO', 'Mageswari', NOW(), NOW()),
(153, '2016-03-24', 'SE/Ennore', 'R.Dhanasekar', NOW(), NOW()),
(153, '2016-03-24', 'SE/PWD', 'A.Jayalaskhmi', NOW(), NOW()),
(153, '2016-03-24', 'DOTE/CPT HOD', 'P.Dhinakar', NOW(), NOW()),


(154, '2017-01-24', 'President', 'V.Jayavel', NOW(), NOW()),
(154, '2017-01-24', 'Secretary', 'P.Manohar', NOW(), NOW()),
(154, '2017-01-24', 'SE?TANGEDCO/Central', 'T.A.Seralathan', NOW(), NOW()),
(154, '2017-01-24', 'GM/HRM.TANGEDCO', 'Mageswari', NOW(), NOW()),
(154, '2017-01-24', 'SE/PWD', 'V.Jayaraman', NOW(), NOW()),
(154, '2017-01-24', 'DOTE/CPT HOD', 'E.M.Srinivasan', NOW(), NOW()),
(154, '2017-01-24', 'Employment & Training', 'N.Manoharan', NOW(), NOW()),
(154, '2017-01-24', 'SE?CEA', 'Gopinadhan Pillai', NOW(), NOW()),

(155, '2017-03-30', 'Secretary', 'P.Manohar', NOW(), NOW()),
(155, '2017-03-30', 'GM/HRM.TANGEDCO', 'Mageswari', NOW(), NOW()),
(155, '2017-03-30', 'SE/TANGEDCO/Ennore', 'R.Anandraj', NOW(), NOW()),
(155, '2017-03-30', 'NPTI', 'Jayasamraj', NOW(), NOW()),
(155, '2017-03-30', 'DOTE/CPT HOD', 'E.M.Srinivasan', NOW(), NOW()),
(155, '2017-03-30', 'Employment & Training', 'N.Manoharan', NOW(), NOW()),


(156, '2018-01-24', 'President', 'P.Manohar', NOW(), NOW()),
(156, '2018-01-24', 'GM/HRM.TANGEDCO', 'Mageswari', NOW(), NOW()),
(156, '2018-01-24', 'NPTI', 'Giriraj kumar', NOW(), NOW()),
(156, '2018-01-24', 'DOTE/CPT HOD', 'E.M.Srinivasan', NOW(), NOW()),

(157, '2018-03-23', 'president', 'P.Manohar', NOW(), NOW()),
(157, '2018-03-23', 'secretary', 'P.Palanisamy', NOW(), NOW()),
(157, '2018-03-23', 'GM/HRM.TANGEDCO', 'Mageswari', NOW(), NOW()),
(157, '2018-03-23', 'SE/PWD', 'C.Jeyamani Mouli', NOW(), NOW()),


(158, '2022-04-13', 'president', 'G.Joseph Arockiadoss', NOW(), NOW()),
(158, '2022-04-13', 'secretary', 'S.Sujata', NOW(), NOW()),
(158, '2022-04-13', 'GM/HRM.TANGEDCO', 'P.Baskar', NOW(), NOW()),
(158, '2022-04-13', 'DGM/NLC', 'E.Subramanian', NOW(), NOW()),
(158, '2022-04-13', 'NPTI', 'S.Selvam', NOW(), NOW()),
(158, '2022-04-13', 'SE/PWD', 'thillaikarasi', NOW(), NOW()),
(158, '2022-04-13', 'DOTE/CPT HOD', 'P.Dhinakar', NOW(), NOW()),

(159, '2023-12-15', 'president', 'G.Joseph Arockiadoss', NOW(), NOW()),
(159, '2023-12-15', 'secretary', 'S.Sujata', NOW(), NOW()),
(159, '2023-12-15', 'GM/NLC', 'E.Subramanian', NOW(), NOW()),
(159, '2023-12-15', 'NPTI', 'K.Muthukumar', NOW(), NOW()),
(159, '2023-12-15', 'SE/PWD', 'thillaikarasi', NOW(), NOW()),
(159, '2023-12-15', 'DOTE/CPT HOD', 'P.Dhinakar', NOW(), NOW()),
(159, '2023-12-15', 'Employment & Training', 'R.prabakaran', NOW(), NOW()),

(160, '2024-12-20', 'president', 'G.Joseph Arockiadoss', NOW(), NOW()),
(160, '2024-12-20', 'secretary', 'S.Sujata', NOW(), NOW()),
(160, '2024-12-20', 'GM/HRM.TANGEDCO', 'M.Kalaiselvi', NOW(), NOW()),
(160, '2024-12-20', 'DGM/NLC', 'K.R.Jayakumar', NOW(), NOW()),
(160, '2024-12-20', 'SE/PWD', 'thillaikarasi', NOW(), NOW()),
(160, '2024-12-20', 'DOTE/CPT HOD', 'P.Dhinakar', NOW(), NOW()),
(160, '2024-12-20', 'Employment & Training', 'K.Karpagam', NOW(), NOW()),

(161, '2026-06-23', 'president', 'V.Ramakrishnan', NOW(), NOW()),
(161, '2026-06-23', 'secretary', 'N.Hema', NOW(), NOW()),
(161, '2026-06-23', 'DGM/NLC', 'K.R.Jayakumar', NOW(), NOW()),
(161, '2026-06-23', 'DOTE/CPT HOD', 'P.Dhinakar', NOW(), NOW()),
(161, '2026-06-23', 'NPTI', 'S.Amrithavalli', NOW(), NOW()),
(161, '2026-06-23', 'SE/PWD', 'S.K.Sujatha', NOW(), NOW());


ALTER TABLE cc_board_details
RENAME TO cc_board_details_bk;

BEGIN;

DELETE FROM ccl_forma_meta
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM mapping_digi_cls
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM tnelb_addressproof_cl
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM tnelb_banksolvency_a
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM equipmentforma_tbls
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM tnelb_cl_validitychecks
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM cl_staff_tbl
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM tnelb_temp_uploaded_documents
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM cl_ownership_table
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM cl_forma_signs
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM cl_staff_detail_adminstore
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

DELETE FROM tnelb_equimentsuser_cl
WHERE application_id IN (
    'AAEA26000001',
    'AAEA26000002',
    'AAEA26000003'
);

COMMIT;

select * from cl_staff_tbl; where staff_cc_no ='CC20260900009' and staff_cc_validity_from ='A';

delete  from cl_staff_tbl where staff_cc_no, staff_cc_validity_from, staff_cc_validity_to, staff_cc_first_issue staff_designation
where application_id ='RAEA26000002';

DELETE FROM cl_staff_tbl
WHERE id IN (
    SELECT id
    FROM (
        SELECT
            id,
            ROW_NUMBER() OVER (
                PARTITION BY
                    staff_cc_no
                 
                    
                ORDER BY id ASC
            ) AS rn
        FROM cl_staff_tbl
        WHERE application_id = 'RAEA26000002'
    ) AS duplicates
    WHERE rn > 1
);
staff_designation

select * from ccl_forma_meta where application_id ='DAEA26000004';

update ccl_forma_meta set appl_type='D' where application_id ='DAEA26000004';
update cl_staff_tbl set staff_status ='D' where staff_cc_no ='CC20260900003' and staff_status ='A';

update cl_staff_tbl set staff_status ='D' where staff_cc_no ='CB20260900004' and staff_status ='A';

update cl_staff_tbl set staff_status ='D' where staff_cc_no ='CB20261100002' and staff_status ='A';

update cl_staff_tbl set staff_status ='D' where staff_cc_no ='CB20260900003' and staff_status ='A';

update cl_staff_tbl set staff_status ='D' where staff_cc_no ='CB20260900002' and staff_status ='A';

update cl_staff_tbl set staff_status ='D' where staff_cc_no ='CB20260900001' and staff_status ='A';

update cl_staff_tbl set staff_status ='D' where staff_cc_no ='CC20260900001' and staff_status ='A';


update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20261000002' and staff_cc_validity_to ='2026-10-13';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20261000001';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20260900012';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20260900009';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20260900007';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20260900005';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20260900004';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20260900003';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20260800013';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CC20260800011';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CB20261000001';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CB20260900005';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CB20260900004';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CB20260900003';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CB20260900002';

update cl_staff_tbl set staff_status ='A' where staff_cc_no ='CB20260900001';


select * from mapping_digi_cls where application_id ='DAEA26000002';

update mapping_digi_cls set application_id ='DAEA26000002' where temp_app_id ='TEMP202611050002';

select * from cl_staff_tbl where application_id='RAEA26000002';

select * from mapping_digi_cls order by id desc limit 1;

select * from ccl_forma_meta order by id desc limit 1;

update ccl_forma_meta set application_id ='DAEA26000002' id="2"; 

delete from payments where application_id='AEA26000006' and id IN('38', '39', '48');

select * from ccl_forma_meta order by id desc;

select * from cl_ownership_table where application_id='RAEA26000011' and proprietor_flag='1' ;

select count(*) from cl_ownership_table where application_id='RAEA26000011' and proprietor_flag='0';

update cl_ownership_table set proprietor_flag ='1' where application_id='RAEA26000011' and proprietor_flag='0';


select valid_to from cl_forma_lic where application_id ='RAEA26000011';

update cl_forma_lic set valid_to='2028-12-09' where application_id ='RAEA26000011';


update ccl_forma_meta set application_status ='A', processed_by= 'PR', payment_status='paid' where application_id='RAEA26000011';

delete from cl_staff_tbl where application_id='AEA26000003' and staff_cc_no IN('CB20260900005', 'CB20260900004', 'CB20260900002');

delete from cl_staff_tbl where application_id='RAEA26000002' and staff_category='B';
BEGIN
INSERT INTO cl_staff_tbl (
    login_id,
    application_id,
    staff_category,
    staff_cc_no,
    staff_cc_validity_from,
    staff_cc_validity_to,
    appointment_letter,
    consent_letter,
    staff_flag,
    created_at,
    updated_at,
    staff_cc_first_issue,
    app_doc,
    cons_doc,
    row_index,
    staff_status,
    staff_designation,
    staff_name,
    form_name,
    license_name,
    appl_type
) VALUES (
    'tnelb_1136',
    'AAEA26000003',
    'B',
    'CB20261000001',
   
    '2026-10-01',
    '2029-09-30',
    NULL,
    NULL,
    1,
    '2026-11-10 10:41:13',
    '2026-11-10 10:41:13',
    '2026-10-01',
    NULL,
    'uploads/prod/EA/New_applications/QD/20261103_1543_tnelb_1136_L8_QCD5.pdf',
    5,
    'A',
    NULL,
    'Gokulakrishnan E',
    'A',
    'EA',
    'A'
);


update ccl_forma_meta set license_number ='LEA20261100002' where application_id='AEA26000003';

update ccl_forma_meta set license_number ='LEA20261100002' where application_id='RAEA26000002';
select * from ccl_forma_meta where application_id='AAEA26000003';

select * from mst_filepath_cl_tbl;
delete from mst_filepath_cl_tbl order by id desc limit 1;

update mst_filepath_cl_tbl set filepath_pro ='uploads/prod/EA/Digitization/QD/' where form_module='QC APPOINTMENT DOCUMENT' and appl_type='D';

DELETE FROM mst_filepath_cl_tbl
WHERE id = (
    SELECT id
    FROM mst_filepath_cl_tbl
    where form_module='QC APPOINTMENT DOCUMENT' and appl_type='R'
    and filepath_pro ='uploads/prod/EA/Digitization/QD/'
);
delete from  ccl_forma_meta where application_id ='RAEA26000005';
select * from mst_filepath_cl_tbl where appl_type='A';

update ccl_forma_meta set ownership_doc ='uploads/prod/EA/Digitization/OD/20261113_1805_tnelb_1136_L8_OD.pdf' where application_id ='AAEA26000003'


select * from cl_staff_tbl where application_id='AEA26000005';

select valid_to from cl_forma_lic where application_id='RAEA26000007';

delete from cl_forma_lic where application_id ='RAEA26000007';

update ccl_forma_meta set application_status ='P', payment_status ='paid' where application_id ='RAEA26000007';

select valid_to, updated_at, application_id,license_number  from cl_forma_lic  where license_number ='LEA20261100006';

update cl_forma_lic set valid_to='2027-10-25' where application_id='AEA26000009';

select previous_application_number from ccl_forma_meta where application_id ='RAEA26000006';
INSERT INTO cl_staff_tbl (
    login_id,
    application_id,
    staff_category,
    staff_cc_no,
    staff_cc_validity_from,
    staff_cc_validity_to,
    appointment_letter,
    consent_letter,
    staff_flag,
    created_at,
    updated_at,
    staff_cc_first_issue,
    app_doc,
    cons_doc,
    row_index,
    staff_status,
    staff_designation,
    staff_name,
    form_name,
    license_name,
    appl_type
) VALUES (
    'tnelb_1121',
    'RAEA26000006',
    'QC',
    'CC20260900012',
    '2026-09-28',
    '2029-09-27',
    NULL,
    NULL,
    1,
    '2026-11-10 10:41:13',
    '2026-11-10 10:41:13',
    '2026-09-28',
    NULL,
    NULL,
    6,
    'A',
    NULL,
    'hema nagarajan',
    'A',
    'EA',
    'A'
);

delete from cl_staff_tbl where application_id='RAEA26000006' and staff_cc_no ='CC20260900012'; 

update ccl_forma_meta set payment_status='paid', application_status='P' where application_id='RAEA26000010';

UPDATE cl_staff_tbl
SET staff_status = 'D'
WHERE staff_cc_no NOT IN ('CC20260900012', 'CC20260900003');


UPDATE cl_staff_tbl
SET staff_status = 'A'
where staff_cc_no ='CB20260900001' and staff_cc_validity_from ='2026-09-18' and  staff_cc_validity_to ='2029-09-17' and staff_cc_first_issue='2026-09-18';


select count(*) from cl_staff_tbl where staff_cc_no ='CC20260900003' and staff_status='A' and staff_cc_validity_from ='2026-09-10' and  staff_cc_validity_to ='2030-09-09' and staff_cc_first_issue='2026-09-10';

--    OR staff_cc_no IS NULL;
select count(*) from cl_staff_tbl where staff_cc_no ='CB20260900001' and staff_cc_validity_from ='2026-09-18' and  staff_cc_validity_to ='2029-09-17' and staff_cc_first_issue='2026-09-18';
select count(*) from cl_staff_tbl where staff_cc_no ='CB20260900001'; and staff_flag='1' and staff_status='A';

select count(*) from cl_staff_tbl where staff_cc_no ='CB20260900003' and staff_flag='1' and staff_status='A';


update 

INSERT INTO cl_staff_tbl (
    login_id,
    application_id,
    staff_category,
    staff_cc_no,
    staff_cc_validity_from,
    staff_cc_validity_to,
    appointment_letter,
    consent_letter,
    staff_flag,
    created_at,
    updated_at,
    staff_cc_first_issue,
    app_doc,
    cons_doc,
    row_index,
    staff_status,
    staff_designation,
    staff_name,
    form_name,
    license_name,
    appl_type
) VALUES (
    'tnelb_1136',
    'AEA26000005',
    'B',
    'CB20260900005',
    '2026-09-28',
    '2029-09-27',
    NULL,
    NULL,
    1,
    '2026-11-10 10:41:13',
    '2026-11-10 10:41:13',
    '2026-09-28',
    NULL,
    NULL,
    6,
    'A',
    NULL,
    'hema nagarajan',
    'A',
    'EA',
    'A'
);


delete from ccl_forma_meta where application_id='RAEA26000003';

update ccl_forma_meta set license_number ='LEA20261100004' where application_id =''

DELETE FROM ccl_forma_meta
WHERE id = (
    SELECT id
    FROM ccl_forma_meta
    WHERE application_id = 'RAEA26000006'

    ORDER BY id DESC
    LIMIT 1
);

DELETE FROM cl_staff_tbl
WHERE id = (
    SELECT id
    FROM cl_staff_tbl
    WHERE staff_cc_no = 'CC20260900012'
    and staff_category ='C'
      AND application_id = 'RAEA26000006'

    ORDER BY id DESC
    LIMIT 1
);

INSERT INTO cl_staff_tbl (
    login_id,
    application_id,
    staff_category,
    staff_cc_no,
    staff_cc_validity_from,
    staff_cc_validity_to,
    appointment_letter,
    consent_letter,
    staff_flag,
    created_at,
    updated_at,
    staff_cc_first_issue,
    app_doc,
    cons_doc,
    row_index,
    staff_status,
    staff_designation,
    staff_name,
    form_name,
    license_name,
    appl_type
) VALUES (
    'tnelb_1121',
    'RAEA26000006',
    'B',
    'CB20260900004',
    '2026-09-28',
    '2029-09-30',
    NULL,
    NULL,
    1,
    '2026-11-10 10:41:13',
    '2026-11-10 10:41:13',
    '2027-09-28',
    NULL,
    NULL,
    6,
    'A',
    NULL,
    'hema nagarajan',
    'A',
    'EA',
    'N'
);



INSERT INTO cl_staff_tbl (
    login_id,
    application_id,
    staff_category,
    staff_cc_no,
    staff_cc_validity_from,
    staff_cc_validity_to,
    appointment_letter,
    consent_letter,
    staff_flag,
    created_at,
    updated_at,
    staff_cc_first_issue,
    app_doc,
    cons_doc,
    row_index,
    staff_status,
    staff_designation,
    staff_name,
    form_name,
    license_name,
    appl_type
) VALUES (
    'tnelb_1136',
    'AEA26000003',
    'B',
    'CB20260900003',
    '2026-09-24',
    '2029-09-23',
    NULL,
    NULL,
    1,
    '2026-11-10 10:41:13',
    '2026-11-10 10:41:13',
    '2026-09-24',
    NULL,
    NULL,
    6,
    'A',
    NULL,
    'hema nagarajan',
    'A',
    'EA',
    'N'
);



INSERT INTO cl_staff_tbl (
    login_id,
    application_id,
    staff_category,
    staff_cc_no,
    staff_cc_validity_from,
    staff_cc_validity_to,
    appointment_letter,
    consent_letter,
    staff_flag,
    created_at,
    updated_at,
    staff_cc_first_issue,
    app_doc,
    cons_doc,
    row_index,
    staff_status,
    staff_designation,
    staff_name,
    form_name,
    license_name,
    appl_type
) VALUES (
    'tnelb_1136',
    'AEA26000003',
    'B',
    'CB20260900002',
    '2026-09-23',
    '2029-09-22',
    NULL,
    NULL,
    1,
    '2026-11-10 10:41:13',
    '2026-11-10 10:41:13',
    '2026-09-24',
    NULL,
    NULL,
    6,
    'A',
    NULL,
    'hema nagarajan',
    'A',
    'EA',
    'N'
);




INSERT INTO cl_staff_tbl (
    login_id,
    application_id,
    staff_category,
    staff_cc_no,
    staff_cc_validity_from,
    staff_cc_validity_to,
    appointment_letter,
    consent_letter,
    staff_flag,
    created_at,
    updated_at,
    staff_cc_first_issue,
    app_doc,
    cons_doc,
    row_index,
    staff_status,
    staff_designation,
    staff_name,
    form_name,
    license_name,
    appl_type
) VALUES (
    'tnelb_1136',
    'AEA26000003',
    'B',
    'CB20260900001',
    '2026-09-18',
    '2029-09-17',
    NULL,
    NULL,
    1,
    '2026-11-10 10:41:13',
    '2026-11-10 10:41:13',
    '2026-09-18',
    NULL,
    NULL,
    6,
    'A',
    NULL,
    'hema nagarajan',
    'A',
    'EA',
    'N'
);

select * from cl_staff_tbl where application_id='RAEA26000008' and staff_cc_no='CC20260900007';

select * from payments where application_id ='RAEA26000008';

update cl_staff_tbl set staff_status='D' where staff_cc_no='CC20260900004' and staff_category='QC';

select * from calc_fees('R', '8', 'LEA20261100006');

select * from cl_staff_tbl where application_id ='RAEA26000002' and staff_category='OTHERS' and staff_flag='1';


delete from cl_staff_tbl where application_id ='RAEA26000002' and staff_category='OTHERS';
 $paymentDetails = DB::select("
                SELECT * FROM calc_fees(:appl_type, :licence_id, :issued_licence)
                ", [
                'appl_type' => $appl_type,
                'licence_id' => $form->id,
                'issued_licence' => $issued_licence,
            ]);

select * from calc_fees('R', '8', 'LEA20261100002');

select * from calc_fees('N', '8', '0');


DECLARE

    /* =========================================================
       BASIC VARIABLES
       ========================================================= */

    v_today_date         DATE := CURRENT_DATE;
    v_expiry_date        DATE := NULL;

    v_validity_months    INTEGER := 0;
    v_month_diff         INTEGER := NULL;
    v_late_months        INTEGER := 0;

    v_late_fee           NUMERIC := 0;
    v_base_fee           NUMERIC := 0;
    v_total_fee          NUMERIC := 0;

    v_fees_start_date    DATE := NULL;
    v_certificate_name   TEXT := NULL;

    /* =========================================================
       LICENCE NUMBER VARIABLES
       ========================================================= */

    v_clean_licence      TEXT := NULL;
    v_prefix             TEXT := NULL;
    v_num_text           TEXT := NULL;

    v_num_int            BIGINT := NULL;
    v_num_ltrim_int      BIGINT := NULL;

BEGIN

    /* =========================================================
       1. GET CERTIFICATE / LICENCE NAME
       ========================================================= */

    SELECT ml.licence_name
    INTO v_certificate_name
    FROM public.mst_licences ml
    WHERE ml.id = p_licence_id
    LIMIT 1;

    /* =========================================================
       2. GET BASE FEE
       ========================================================= */

    SELECT
        tf.fees,
        tf.start_date
    INTO
        v_base_fee,
        v_fees_start_date
    FROM public.tnelb_fees tf
    WHERE tf.cert_licence_id = p_licence_id
      AND tf.fees_type = p_form_type
      AND tf.start_date <= v_today_date
    ORDER BY tf.start_date DESC
    LIMIT 1;

    /* =========================================================
       3. IF BASE FEE NOT FOUND
       ========================================================= */

    IF v_base_fee IS NULL THEN
        v_base_fee := 0;
    END IF;

    /* =========================================================
       4. NON-RENEWAL APPLICATION
       ========================================================= */

    IF p_form_type <> 'R' THEN

        v_total_fee := v_base_fee;

        RETURN QUERY
        SELECT
            v_expiry_date,
            v_today_date,
            v_validity_months,
            v_month_diff,
            v_late_months,
            v_late_fee,
            v_base_fee,
            v_total_fee,
            p_form_type,
            'BASE FEE APPLICABLE'::TEXT,
            v_fees_start_date,
            v_certificate_name;

        RETURN;

    END IF;

    /* =========================================================
       5. CLEAN LICENCE NUMBER
       ========================================================= */

    v_clean_licence := UPPER(
        REGEXP_REPLACE(
            COALESCE(p_issued_licence_no, ''),
            '[[:space:]]+',
            '',
            'g'
        )
    );

    /* =========================================================
       6. GET EXPIRY DATE FROM cl_forma_lic

       Used for Form A / EA licence.
       ========================================================= */

    SELECT
        cfl.valid_to::DATE
    INTO
        v_expiry_date
    FROM public.cl_forma_lic cfl
    WHERE UPPER(
              REGEXP_REPLACE(
                  COALESCE(cfl.license_number, ''),
                  '[[:space:]]+',
                  '',
                  'g'
              )
          ) = v_clean_licence
    ORDER BY cfl.id DESC
    LIMIT 1;

    /* =========================================================
       7. GET EXPIRY DATE FROM cc_forms_cert
       ========================================================= */

    IF v_expiry_date IS NULL THEN

        SELECT
            cfc.valid_to::DATE
        INTO
            v_expiry_date
        FROM public.cc_forms_cert cfc
        WHERE UPPER(
                  REGEXP_REPLACE(
                      COALESCE(cfc.certificate_no, ''),
                      '[[:space:]]+',
                      '',
                      'g'
                  )
              ) = v_clean_licence
        ORDER BY cfc.cc_id DESC
        LIMIT 1;

    END IF;

    /* =========================================================
       8. GET EXPIRY DATE FROM cc_form_w_cert
       ========================================================= */

    IF v_expiry_date IS NULL THEN

        SELECT
            cwc.valid_to::DATE
        INTO
            v_expiry_date
        FROM public.cc_form_w_cert cwc
        WHERE UPPER(
                  REGEXP_REPLACE(
                      COALESCE(cwc.certificate_no, ''),
                      '[[:space:]]+',
                      '',
                      'g'
                  )
              ) = v_clean_licence
        ORDER BY cwc.cc_id DESC
        LIMIT 1;

    END IF;

    /* =========================================================
       9. GET EXPIRY DATE FROM cc_form_wh_cert
       ========================================================= */

    IF v_expiry_date IS NULL THEN

        SELECT
            cwh.valid_to::DATE
        INTO
            v_expiry_date
        FROM public.cc_form_wh_cert cwh
        WHERE UPPER(
                  REGEXP_REPLACE(
                      COALESCE(cwh.certificate_no, ''),
                      '[[:space:]]+',
                      '',
                      'g'
                  )
              ) = v_clean_licence
        ORDER BY cwh.cc_id DESC
        LIMIT 1;

    END IF;

/* =========================================================
       9. GET EXPIRY DATE FROM cc_form_p_cert
       ========================================================= */

    IF v_expiry_date IS NULL THEN

        SELECT
            cp.valid_to::DATE
        INTO
            v_expiry_date
        FROM public.cc_form_p_cert cp
        WHERE UPPER(
                  REGEXP_REPLACE(
                      COALESCE(cp.certificate_no, ''),
                      '[[:space:]]+',
                      '',
                      'g'
                  )
              ) = v_clean_licence
        ORDER BY cp.cc_id DESC
        LIMIT 1;

    END IF;

    /* =========================================================
       10. GET PREFIX AND NUMBER
       ========================================================= */

    v_prefix := REGEXP_REPLACE(
        v_clean_licence,
        '[0-9].*$',
        ''
    );

    v_num_text := REGEXP_REPLACE(
        v_clean_licence,
        '^[^0-9]*',
        ''
    );

    /* =========================================================
       11. CONVERT NUMBER SAFELY
       ========================================================= */

    IF v_num_text IS NOT NULL
       AND v_num_text <> '' THEN

        BEGIN

            v_num_int := v_num_text::BIGINT;

        EXCEPTION
            WHEN invalid_text_representation
              OR numeric_value_out_of_range
            THEN
                v_num_int := NULL;
        END;

        BEGIN

            v_num_ltrim_int :=
                LTRIM(
                    v_num_text,
                    '0'
                )::BIGINT;

        EXCEPTION
            WHEN invalid_text_representation
              OR numeric_value_out_of_range
            THEN
                v_num_ltrim_int := NULL;
        END;

    END IF;

    /* =========================================================
       12. LEGACY SCERT
       ========================================================= */

    IF v_expiry_date IS NULL
       AND v_num_int IS NOT NULL THEN

        BEGIN

            SELECT
                s.expiry_date::DATE
            INTO
                v_expiry_date
            FROM public.scert s
            WHERE s.certificate_no::BIGINT = v_num_int
            ORDER BY s.id DESC
            LIMIT 1;

        EXCEPTION
            WHEN invalid_text_representation
              OR numeric_value_out_of_range
            THEN
                v_expiry_date := NULL;
        END;

    END IF;

    /* =========================================================
       13. LEGACY WCERT
       ========================================================= */

    IF v_expiry_date IS NULL
       AND v_num_int IS NOT NULL THEN

        BEGIN

            SELECT
                w.expiry_date::DATE
            INTO
                v_expiry_date
            FROM public.wcert w
            WHERE w.certificate_no::BIGINT = v_num_int
            ORDER BY w.id DESC
            LIMIT 1;

        EXCEPTION
            WHEN invalid_text_representation
              OR numeric_value_out_of_range
            THEN
                v_expiry_date := NULL;
        END;

    END IF;

    /* =========================================================
       14. LEGACY WHCERT
       ========================================================= */

    IF v_expiry_date IS NULL
       AND v_num_int IS NOT NULL THEN

        BEGIN

            SELECT
                wh.expiry_date::DATE
            INTO
                v_expiry_date
            FROM public.whcert wh
            WHERE wh.certificate_no::BIGINT = v_num_int
            ORDER BY wh.id DESC
            LIMIT 1;

        EXCEPTION
            WHEN invalid_text_representation
              OR numeric_value_out_of_range
            THEN
                v_expiry_date := NULL;
        END;

    END IF;

    /* =========================================================
       15. TRY LEADING-ZERO NUMBER FOR LEGACY TABLES
       ========================================================= */

    IF v_expiry_date IS NULL
       AND v_num_ltrim_int IS NOT NULL
       AND v_num_ltrim_int <> v_num_int THEN

        /* -----------------------------------------------------
           SCERT
           ----------------------------------------------------- */

        BEGIN

            SELECT
                s.expiry_date::DATE
            INTO
                v_expiry_date
            FROM public.scert s
            WHERE s.certificate_no::BIGINT = v_num_ltrim_int
            ORDER BY s.id DESC
            LIMIT 1;

        EXCEPTION
            WHEN invalid_text_representation
              OR numeric_value_out_of_range
            THEN
                v_expiry_date := NULL;
        END;

        /* -----------------------------------------------------
           WCERT
           ----------------------------------------------------- */

        IF v_expiry_date IS NULL THEN

            BEGIN

                SELECT
                    w.expiry_date::DATE
                INTO
                    v_expiry_date
                FROM public.wcert w
                WHERE w.certificate_no::BIGINT = v_num_ltrim_int
                ORDER BY w.id DESC
                LIMIT 1;

            EXCEPTION
                WHEN invalid_text_representation
                  OR numeric_value_out_of_range
                THEN
                    v_expiry_date := NULL;
            END;

        END IF;

        /* -----------------------------------------------------
           WHCERT
           ----------------------------------------------------- */

        IF v_expiry_date IS NULL THEN

            BEGIN

                SELECT
                    wh.expiry_date::DATE
                INTO
                    v_expiry_date
                FROM public.whcert wh
                WHERE wh.certificate_no::BIGINT = v_num_ltrim_int
                ORDER BY wh.id DESC
                LIMIT 1;

            EXCEPTION
                WHEN invalid_text_representation
                  OR numeric_value_out_of_range
                THEN
                    v_expiry_date := NULL;
            END;

        END IF;

    END IF;

    select valid_to from cl_forma_lic where application_id='AAEA26000010';

    DELETE FROM cl_forma_lic
WHERE application_id = 'AAEA26000010';


    ALTER TABLE public.ccl_forma_meta
    ADD COLUMN reject_reason TEXT;

    /* =========================================================
       16. VALIDITY MONTHS

       mst_fees_validity does NOT contain validity_months.
       Keep the return value as 0.

       This does NOT affect the fee calculation.
       ========================================================= */

    v_validity_months := 0;

    /* =========================================================
       17. NO EXPIRY DATE FOUND
       ========================================================= */

    IF v_expiry_date IS NULL THEN

        v_total_fee := v_base_fee;

        RETURN QUERY
        SELECT
            v_expiry_date,
            v_today_date,
            v_validity_months,
            v_month_diff,
            v_late_months,
            v_late_fee,
            v_base_fee,
            v_total_fee,
            p_form_type,
            'EXPIRY DATE NOT FOUND - BASE FEE APPLICABLE'::TEXT,
            v_fees_start_date,
            v_certificate_name;

        RETURN;

    END IF;

    /* =========================================================
       18. DEBUG NOTICE
       ========================================================= */

    RAISE NOTICE
        'Licence: %, Expiry: %, Today: %, Validity: %',
        v_clean_licence,
        v_expiry_date,
        v_today_date,
        v_validity_months;

    /* =========================================================
       19. LICENCE NOT EXPIRED

       LATE FEE PERIOD:
       3 MONTHS BEFORE VALID_TO
       ========================================================= */

    IF v_expiry_date >= v_today_date THEN

        /* -----------------------------------------------------
           LATE FEE PERIOD START DATE

           Example:

           valid_to        = 2027-10-01
           fees_start_date = 2027-07-01
           ----------------------------------------------------- */

        v_fees_start_date :=
            (
                v_expiry_date
                - MAKE_INTERVAL(months => 3)
            )::DATE;

        /* -----------------------------------------------------
           BEFORE 3-MONTH LATE FEE PERIOD
           ----------------------------------------------------- */

        IF v_today_date < v_fees_start_date THEN

            v_late_months := 0;
            v_late_fee := 0;
            v_total_fee := v_base_fee;

            RETURN QUERY
            SELECT
                v_expiry_date,
                v_today_date,
                v_validity_months,
                v_month_diff,
                v_late_months,
                v_late_fee,
                v_base_fee,
                v_total_fee,
                p_form_type,
                'TOO EARLY - LATE FEE PERIOD STARTS 3 MONTHS BEFORE EXPIRY'::TEXT,
                v_fees_start_date,
                v_certificate_name;

            RETURN;

        END IF;

        /* =====================================================
           20. GET LATE FEE PER MONTH
           ===================================================== */

        SELECT
            tf.fees
        INTO
            v_late_fee
        FROM public.tnelb_fees tf
        WHERE tf.cert_licence_id = p_licence_id
          AND tf.fees_type = 'L'
          AND tf.start_date <= v_today_date
        ORDER BY tf.start_date DESC
        LIMIT 1;

        IF v_late_fee IS NULL THEN
            v_late_fee := 0;
        END IF;

        /* =====================================================
           21. CALCULATE LATE MONTHS

           valid_to = 2027-10-01

           2027-07-01 = 1 month
           2027-08-01 = 2 months
           2027-09-01 = 3 months
           2027-10-01 = 3 months maximum
           ===================================================== */

        v_late_months := 0;

        /* -----------------------------------------------------
           FIRST MONTH
           ----------------------------------------------------- */

        IF v_today_date >=
           (
                v_expiry_date
                - MAKE_INTERVAL(months => 3)
            )::DATE
        THEN

            v_late_months := 1;

        END IF;

        /* -----------------------------------------------------
           SECOND MONTH
           ----------------------------------------------------- */

        IF v_today_date >=
           (
                v_expiry_date
                - MAKE_INTERVAL(months => 2)
            )::DATE
        THEN

            v_late_months := 2;

        END IF;

        /* -----------------------------------------------------
           THIRD MONTH
           ----------------------------------------------------- */

        IF v_today_date >=
           (
                v_expiry_date
                - MAKE_INTERVAL(months => 1)
            )::DATE
        THEN

            v_late_months := 3;

        END IF;

        /* -----------------------------------------------------
           MAXIMUM 3 MONTHS
           ----------------------------------------------------- */

        IF v_late_months > 3 THEN
            v_late_months := 3;
        END IF;

        /* =====================================================
           22. TOTAL FEE
           ===================================================== */

        v_total_fee :=
            v_base_fee
            + (
                v_late_months * v_late_fee
            );

        /* =====================================================
           23. RETURN RENEWAL FEE
           ===================================================== */

        RETURN QUERY
        SELECT
            v_expiry_date,
            v_today_date,
            v_validity_months,
            v_month_diff,
            v_late_months,
            v_late_fee,
            v_base_fee,
            v_total_fee,
            p_form_type,
            FORMAT(
                'WITHIN 3 MONTH RENEWAL PERIOD - LATE FEE FOR %s MONTH(S)',
                v_late_months
            )::TEXT,
            v_fees_start_date,
            v_certificate_name;

        RETURN;

    END IF;

    /* =========================================================
       24. LICENCE EXPIRED
       ========================================================= */

    v_month_diff :=
        (
            EXTRACT(
                YEAR FROM AGE(
                    v_today_date,
                    v_expiry_date
                )
            ) * 12
            +
            EXTRACT(
                MONTH FROM AGE(
                    v_today_date,
                    v_expiry_date
                )
            )
        )::INTEGER;

  
/* =========================================================
   25. EXPIRED WITHIN ONE YEAR
   ========================================================= */

IF v_today_date <=
   (
        v_expiry_date
        + INTERVAL '1 year'
    )::DATE
THEN

    /* -----------------------------------------------------
       GET FRESH / NORMAL FEE
       ----------------------------------------------------- */

    SELECT
        tf.fees,
        tf.start_date
    INTO
        v_total_fee,
        v_fees_start_date
    FROM public.tnelb_fees tf
    WHERE tf.cert_licence_id = p_licence_id
      AND tf.fees_type = 'N'
      AND tf.start_date <= v_today_date
    ORDER BY tf.start_date DESC
    LIMIT 1;

    IF v_total_fee IS NULL THEN
        v_total_fee := 0;
    END IF;

    /* -----------------------------------------------------
       EXPIRED WITHIN ONE YEAR:
       RETURN FRESH FEE AS BASE FEE
       ----------------------------------------------------- */

    v_base_fee := v_total_fee;

    /* -----------------------------------------------------
       RETURN
       ----------------------------------------------------- */

    RETURN QUERY
    SELECT
        v_expiry_date,
        v_today_date,
        v_validity_months,
        v_month_diff,
        0,
        0::NUMERIC,
        v_base_fee,
        v_total_fee,
        'N'::TEXT,
        'EXPIRED - WITHIN 1 YEAR (FRESH FEE APPLICABLE)'::TEXT,
        v_fees_start_date,
        v_certificate_name;

    RETURN;

END IF;


    /* =========================================================
       26. EXPIRED MORE THAN ONE YEAR
       ========================================================= */

    v_late_months := 0;
    v_late_fee := 0;
    v_total_fee := 0;
    v_base_fee := 0;
    v_fees_start_date := NULL;

    RETURN QUERY
    SELECT
        v_expiry_date,
        v_today_date,
        v_validity_months,
        v_month_diff,
        v_late_months,
        v_late_fee,
        v_base_fee,
        v_total_fee,
        p_form_type,
        'EXPIRED BEYOND 1 YEAR - NO FEES APPLICABLE',
        v_fees_start_date,
        v_certificate_name;

    RETURN;

END;

ALTER TABLE payment_transactions
ADD COLUMN qc_fees VARCHAR(200) default NULL;

-- ALteration Query-----------------------------



BEGIN;

DELETE FROM mapping_digi_cls
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_addressproof_cl
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_banksolvency_a
WHERE application_id = 'AAEA26000003';

DELETE FROM equipmentforma_tbls
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_cl_validitychecks
WHERE application_id = 'AAEA26000003';

DELETE FROM cl_staff_tbl
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_temp_uploaded_documents
WHERE application_id = 'AAEA26000003';

DELETE FROM cl_ownership_table
WHERE application_id = 'AAEA26000003';

DELETE FROM cl_forma_signs
WHERE application_id = 'AAEA26000003';

DELETE FROM cl_staff_detail_adminstore
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_equimentsuser_cl
WHERE application_id = 'AAEA26000003';

DELETE FROM ccl_forma_meta
WHERE application_id = 'AAEA26000003';

COMMIT;

BEGIN;

DELETE FROM mapping_digi_cls
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM tnelb_addressproof_cl
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM tnelb_banksolvency_a
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM equipmentforma_tbls
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM tnelb_cl_validitychecks
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM cl_staff_tbl
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM tnelb_temp_uploaded_documents
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM cl_ownership_table
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM cl_forma_signs
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM cl_staff_detail_adminstore
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM tnelb_equimentsuser_cl
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

DELETE FROM ccl_forma_meta
WHERE application_id IN ('AAEA26000003', 'AAEA26000004', 'AAEA26000005');

COMMIT;




select * from history_cl_;
-- 1. Ownership
CREATE TABLE history_cl_ownership_table
(LIKE cl_ownership_table INCLUDING ALL);

-- 2. Staff
CREATE TABLE history_cl_staff_tbl
(LIKE cl_staff_tbl INCLUDING ALL);

-- 3. Applicant Documents
CREATE TABLE history_tnelb_applicant_doc_A
(LIKE "tnelb_applicant_doc_A" INCLUDING ALL);

-- 4. Bank Solvency
CREATE TABLE history_tnelb_banksolvency_a
(LIKE tnelb_banksolvency_a INCLUDING ALL);

-- 5. Attachments
CREATE TABLE history_tnelb_attachments_cl
(LIKE tnelb_attachments_cl INCLUDING ALL);

-- 6. Address Proof
CREATE TABLE history_tnelb_addressproof_cl
(LIKE tnelb_addressproof_cl INCLUDING ALL);

-- 7. Equipment User Details
CREATE TABLE history_tnelb_equimentsuser_cl
(LIKE tnelb_equimentsuser_cl INCLUDING ALL);

-- 8. Equipment Form Details
CREATE TABLE history_equipmentforma_tbls
(LIKE equipmentforma_tbls INCLUDING ALL);

-- 9. Authority Signatories
CREATE TABLE history_cl_forma_signs
(LIKE cl_forma_signs INCLUDING ALL);


select * from history_ccl_forma_meta where application_id='RAEA26000014';


BEGIN;

DELETE FROM mapping_digi_cls
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_addressproof_cl
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_banksolvency_a
WHERE application_id = 'AAEA26000003';

DELETE FROM equipmentforma_tbls
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_cl_validitychecks
WHERE application_id = 'AAEA26000003';

DELETE FROM cl_staff_tbl
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_temp_uploaded_documents
WHERE application_id = 'AAEA26000003';

DELETE FROM cl_ownership_table
WHERE application_id = 'AAEA26000003';

DELETE FROM cl_forma_signs
WHERE application_id = 'AAEA26000003';

DELETE FROM cl_staff_detail_adminstore
WHERE application_id = 'AAEA26000003';

DELETE FROM tnelb_equimentsuser_cl
WHERE application_id = 'AAEA26000003';

DELETE FROM ccl_forma_meta
WHERE application_id = 'AAEA26000003';

COMMIT;