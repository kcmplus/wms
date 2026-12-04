-- Run with psql -v ON_ERROR_STOP=1 in a migrated PostgreSQL test database.
BEGIN;
INSERT INTO users (id,name,email,password) VALUES (-1,'验收','migration-test@example.invalid','unused');
INSERT INTO owner (id,code,name) VALUES (-1,'QHSU','青穗'),(-2,'OTHER','其他货主');
INSERT INTO warehouse (id,code,name) VALUES (-1,'CN-GZ-01','广州'),(-2,'CS','长沙');
INSERT INTO owner_warehouse VALUES (-1,-1,true),(-2,-1,true),(-1,-2,true);
INSERT INTO operator_scope VALUES (-1,-1,-1,'operator');
INSERT INTO zone (id,warehouse_id,code,name) VALUES (-1,-1,'GZ','广州作业区'),(-2,-2,'CS','长沙作业区');
INSERT INTO location (id,warehouse_id,zone_id,code,name,purpose) VALUES
    (-1,-1,-1,'RC','收货暂存','receiving'),(-2,-1,-1,'A','存储位 A','storage'),(-3,-2,-2,'RC','长沙暂存','receiving');
INSERT INTO warehouse_staging_location VALUES (-1,'receiving',-1);
INSERT INTO container (id,warehouse_id,code,kind) VALUES (-1,-1,'T01','tote');
INSERT INTO sku (id,owner_id,sku_code,name,base_unit_code) VALUES
    (-1,-1,'QHSU-RICE-5KG','5 kg 大米','BAG'),(-2,-2,'OTHER-RICE','其他货主大米','BAG');
INSERT INTO sku_unit (sku_id,unit_code,base_unit_code,factor) VALUES
    (-1,'BAG','BAG',1),(-1,'BOX','BAG',4),(-2,'BAG','BAG',1);
INSERT INTO sku_barcode (owner_id,sku_id,unit_code,barcode) VALUES
    (-1,-1,'BAG','069001'),(-1,-1,'BOX','069002'),(-2,-2,'BAG','069001');
INSERT INTO stock_scope VALUES (-1,-1,-1);
INSERT INTO stock_balance (id,owner_id,warehouse_id,sku_id,location_id,quality) VALUES
    (-1,-1,-1,-1,-1,'good'),(-2,-1,-1,-1,-2,'good');
INSERT INTO inbound_order (id,inbound_no,owner_id,warehouse_id,business_type,source_system,source_notice_no)
    VALUES (-1,'IB-1',-1,-1,'purchase','OMS','IN-10'),(-2,'IB-2',-1,-1,'purchase','OMS','IN-11');
INSERT INTO inbound_line (id,inbound_id,owner_id,warehouse_id,line_no,source_line_id,sku_id,unit_code,notified_qty,unit_factor)
    VALUES (-1,-1,-1,-1,1,'10',-1,'BOX',10,4),(-2,-2,-1,-1,1,'20',-1,'BAG',2,1);
INSERT INTO work_commit (id,owner_id,warehouse_id,action,request_id,payload_hash,operator_id,terminal) VALUES
    (-1,-1,-1,'receive','RC1',repeat('a',64),-1,'desktop'),(-2,-1,-1,'putaway','PA1',repeat('b',64),-1,'desktop'),
    (-3,-1,-1,'receive','RC2',repeat('c',64),-1,'desktop');
INSERT INTO receipt (id,receipt_no,inbound_id,owner_id,warehouse_id,commit_id)
    VALUES (-1,'RC01',-1,-1,-1,-1),(-2,'RC02',-2,-1,-1,-3);
INSERT INTO receipt_line (id,receipt_id,inbound_id,inbound_line_id,owner_id,warehouse_id,sku_id,commit_id,container_id,result,qty,balance_id)
    VALUES (-1,-1,-1,-1,-1,-1,-1,-1,-1,'good',40,-1);
INSERT INTO receipt_line (id,receipt_id,inbound_id,inbound_line_id,owner_id,warehouse_id,sku_id,commit_id,container_id,result,qty,reject_reason)
    VALUES (-2,-2,-2,-2,-1,-1,-1,-3,NULL,'rejected',2,'破损');
INSERT INTO stock_event (id,commit_id,owner_id,warehouse_id,sku_id,event_type,balance_id,receipt_line_id)
    VALUES (-1,-1,-1,-1,-1,'receipt',-1,-1);
INSERT INTO stock_ledger (event_id,event_type,leg_no,balance_id,delta_qty,before_qty,after_qty,balance_version)
    VALUES (-1,'receipt',1,-1,40,0,40,1);
UPDATE stock_balance SET on_hand_qty=40,version=1 WHERE id=-1;

INSERT INTO putaway_order (id,putaway_no,owner_id,warehouse_id) VALUES (-1,'PA01',-1,-1);
INSERT INTO putaway_line (id,putaway_id,owner_id,warehouse_id,sku_id,receipt_line_id,source_balance_id,planned_qty)
    VALUES (-1,-1,-1,-1,-1,-1,-1,40);
INSERT INTO putaway_actual (id,putaway_line_id,owner_id,warehouse_id,sku_id,source_balance_id,target_location_id,qty)
    VALUES (-1,-1,-1,-1,-1,-1,-2,40);
UPDATE putaway_actual SET commit_id=-2,target_balance_id=-2 WHERE id=-1;
INSERT INTO stock_event (id,commit_id,owner_id,warehouse_id,sku_id,event_type,balance_id,target_balance_id,putaway_actual_id)
    VALUES (-2,-2,-1,-1,-1,'putaway',-1,-2,-1);
INSERT INTO stock_ledger (event_id,event_type,leg_no,balance_id,delta_qty,before_qty,after_qty,balance_version)
    VALUES (-2,'putaway',1,-1,-40,40,0,2),(-2,'putaway',2,-2,40,0,40,1);
UPDATE stock_balance SET on_hand_qty=0,version=2 WHERE id=-1;
UPDATE stock_balance SET on_hand_qty=40,version=1 WHERE id=-2;
SET CONSTRAINTS ALL IMMEDIATE;

DO $$
BEGIN
    IF (SELECT expected_base_qty FROM inbound_line WHERE id=-1) <> 40
       OR (SELECT count(*) FROM stock_ledger WHERE event_id IN (-1,-2)) <> 3
       OR EXISTS (SELECT b.id FROM stock_balance b LEFT JOIN stock_ledger l ON l.balance_id=b.id
                  WHERE b.id IN (-1,-2) GROUP BY b.id HAVING b.on_hand_qty <> coalesce(sum(l.delta_qty),0)) THEN
        RAISE EXCEPTION 'Rice example did not reconcile';
    END IF;
END;
$$;

CREATE FUNCTION pg_temp.expect_failure(test_sql text, expected_state text) RETURNS void LANGUAGE plpgsql AS $$
BEGIN
    BEGIN
        EXECUTE test_sql;
    EXCEPTION WHEN OTHERS THEN
        IF SQLSTATE = expected_state THEN RETURN; END IF;
        RAISE;
    END;
    RAISE EXCEPTION 'Statement unexpectedly succeeded: %', test_sql;
END;
$$;
SELECT pg_temp.expect_failure(
    $$INSERT INTO sku_barcode (owner_id,sku_id,unit_code,barcode) VALUES (-1,-1,'BOX','069001')$$, '23505');
SELECT pg_temp.expect_failure(
    $$INSERT INTO stock_balance (owner_id,warehouse_id,sku_id,location_id,quality) VALUES (-1,-1,-1,-1,'good')$$, '23505');
SELECT pg_temp.expect_failure(
    $$INSERT INTO stock_balance (owner_id,warehouse_id,sku_id,location_id,quality) VALUES (-1,-1,-1,-3,'good')$$, '23503');
SELECT pg_temp.expect_failure(
    $$UPDATE warehouse_staging_location SET location_id=-2 WHERE warehouse_id=-1$$, '23503');
SELECT pg_temp.expect_failure($$INSERT INTO stock_scope VALUES (-2,-1,-1)$$, '23503');
SELECT pg_temp.expect_failure(
    $$UPDATE receipt_line SET inbound_line_id=-2 WHERE id=-1$$, '23503');
SELECT pg_temp.expect_failure(
    $$UPDATE receipt_line SET balance_id=-1 WHERE id=-2$$, '23514');
SELECT pg_temp.expect_failure(
    $$INSERT INTO work_commit (owner_id,warehouse_id,action,request_id,payload_hash,operator_id,terminal)
      VALUES (-1,-1,'receive','RC1',repeat('a',64),-1,'desktop')$$, '23505');
SELECT pg_temp.expect_failure($$UPDATE stock_balance SET on_hand_qty=-1 WHERE id=-1$$, '23514');
SELECT pg_temp.expect_failure($$UPDATE stock_ledger SET after_qty=0 WHERE event_id=-1$$, '23514');

-- A putaway with only the debit must fail when deferred constraints are checked.
DO $$
BEGIN
    BEGIN
        SET CONSTRAINTS wms_complete_posting DEFERRED;
        INSERT INTO putaway_actual
            (id,putaway_line_id,owner_id,warehouse_id,sku_id,source_balance_id,target_location_id,target_balance_id,qty,commit_id)
            VALUES (-3,-1,-1,-1,-1,-1,-2,-2,1,-2);
        INSERT INTO stock_event
            (id,commit_id,owner_id,warehouse_id,sku_id,event_type,balance_id,target_balance_id,putaway_actual_id)
            VALUES (-3,-2,-1,-1,-1,'putaway',-1,-2,-3);
        INSERT INTO stock_ledger (event_id,event_type,leg_no,balance_id,delta_qty,before_qty,after_qty,balance_version)
            VALUES (-3,'putaway',1,-1,-1,1,0,3);
        SET CONSTRAINTS wms_complete_posting IMMEDIATE;
        RAISE EXCEPTION 'One-sided putaway unexpectedly succeeded';
    EXCEPTION WHEN check_violation THEN
        NULL;
    END;
END;
$$;

-- An accepted opening line must post its full credit in the same transaction.
INSERT INTO opening_import (id,owner_id,warehouse_id,import_no) VALUES (-1,-1,-1,'OP01');
INSERT INTO opening_line (id,import_id,owner_id,warehouse_id,row_no,raw_row,sku_id,balance_id,qty)
    VALUES (-1,-1,-1,-1,1,'{}',-1,-2,2);
SELECT pg_temp.expect_failure(
    $$INSERT INTO stock_event (commit_id,owner_id,warehouse_id,sku_id,event_type,balance_id,opening_line_id)
      VALUES (-2,-1,-1,-1,'opening',-2,-1)$$, '23514');
ROLLBACK;
