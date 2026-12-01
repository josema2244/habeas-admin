-- 04_completo.sql
-- Completa el modelo para que las 14 tablas se usen desde la aplicación.
-- Se puede ejecutar más de una vez: cada cambio revisa primero si ya existe.

BEGIN;

------------------------------------------------------------------
-- 1. Declaraciones (assessments): quién revisa, cuándo y por qué
------------------------------------------------------------------
ALTER TABLE assessments ADD COLUMN IF NOT EXISTS revisado_por INT REFERENCES users(id);
ALTER TABLE assessments ADD COLUMN IF NOT EXISTS revisado_en TIMESTAMPTZ;
ALTER TABLE assessments ADD COLUMN IF NOT EXISTS comentario_revision VARCHAR(250);
ALTER TABLE assessments ADD COLUMN IF NOT EXISTS creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW();

-- Estados y niveles con un solo formato.
ALTER TABLE assessments DROP CONSTRAINT IF EXISTS ck_assessments_estado;
UPDATE assessments SET estado = CASE
  WHEN estado ILIKE 'valid%'  OR estado ILIKE 'aprob%'  THEN 'Validada'
  WHEN estado ILIKE 'rechaz%' OR estado ILIKE 'reject%' OR estado ILIKE 'anul%' OR estado ILIKE 'cancel%' THEN 'Rechazada'
  ELSE 'Pendiente' END;
ALTER TABLE assessments ADD CONSTRAINT ck_assessments_estado
  CHECK (estado IN ('Pendiente', 'Validada', 'Rechazada'));

ALTER TABLE assessments DROP CONSTRAINT IF EXISTS ck_assessments_nivel;
UPDATE assessments SET nivel = CASE
  WHEN nivel ILIKE 'baj%' OR nivel ILIKE 'low%'  THEN 'Bajo'
  WHEN nivel ILIKE 'alt%' OR nivel ILIKE 'high%' THEN 'Alto'
  ELSE 'Medio' END;
ALTER TABLE assessments ADD CONSTRAINT ck_assessments_nivel
  CHECK (nivel IN ('Bajo', 'Medio', 'Alto'));

-- Una declaración revisada tiene que decir quién la revisó.
ALTER TABLE assessments DROP CONSTRAINT IF EXISTS ck_assessments_revision;
UPDATE assessments SET revisado_por = (
         SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.nombre = 'Oficial de cumplimiento' ORDER BY u.id LIMIT 1),
       revisado_en = COALESCE(revisado_en, fecha + 3)
WHERE estado <> 'Pendiente' AND revisado_por IS NULL;
ALTER TABLE assessments ADD CONSTRAINT ck_assessments_revision
  CHECK (estado = 'Pendiente' OR revisado_por IS NOT NULL) NOT VALID;

------------------------------------------------------------------
-- 2. Usuarios: se elimina la columna de texto "area" (ya existe area_id)
------------------------------------------------------------------
DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = 'users' AND column_name = 'area') THEN
    INSERT INTO areas (nombre)
      SELECT DISTINCT TRIM(area) FROM users WHERE area IS NOT NULL AND TRIM(area) <> ''
      ON CONFLICT (nombre) DO NOTHING;
    UPDATE users u SET area_id = a.id
      FROM areas a WHERE u.area_id IS NULL AND a.nombre = TRIM(u.area);
    ALTER TABLE users DROP COLUMN area;
  END IF;
END $$;

------------------------------------------------------------------
-- 3. Incidentes: tipo controlado, estado del caso y quién lo registró
------------------------------------------------------------------
ALTER TABLE incidents ADD COLUMN IF NOT EXISTS estado VARCHAR(15) NOT NULL DEFAULT 'Abierto';
ALTER TABLE incidents ADD COLUMN IF NOT EXISTS registrado_por INT REFERENCES users(id);

ALTER TABLE incidents DROP CONSTRAINT IF EXISTS ck_incidents_tipo;
UPDATE incidents SET tipo = CASE
  WHEN tipo ILIKE 'dem%'   THEN 'Demanda'
  WHEN tipo ILIKE 'sanc%'  OR tipo ILIKE 'multa%' THEN 'Sanción'
  WHEN tipo ILIKE 'brech%' OR tipo ILIKE 'fuga%'  OR tipo ILIKE 'incid%' THEN 'Brecha de seguridad'
  ELSE 'Reclamo' END;
ALTER TABLE incidents ADD CONSTRAINT ck_incidents_tipo
  CHECK (tipo IN ('Reclamo', 'Demanda', 'Sanción', 'Brecha de seguridad'));

ALTER TABLE incidents DROP CONSTRAINT IF EXISTS ck_incidents_estado;
ALTER TABLE incidents ADD CONSTRAINT ck_incidents_estado
  CHECK (estado IN ('Abierto', 'En proceso', 'Cerrado'));

------------------------------------------------------------------
-- 4. Temporadas: tipos en mayúsculas y de una lista fija
------------------------------------------------------------------
ALTER TABLE seasons DROP CONSTRAINT IF EXISTS ck_seasons_tipo;
UPDATE seasons SET tipo = CASE
  WHEN UPPER(tipo) IN ('ELECTORAL', 'VIVIENDA', 'TRIBUTARIA', 'EDUCATIVA', 'LABORAL') THEN UPPER(tipo)
  ELSE 'OTRA' END;
ALTER TABLE seasons ADD CONSTRAINT ck_seasons_tipo
  CHECK (tipo IN ('ELECTORAL', 'VIVIENDA', 'TRIBUTARIA', 'EDUCATIVA', 'LABORAL', 'OTRA'));

-- Nombre de temporada único
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'uq_seasons_nombre') THEN
    ALTER TABLE seasons ADD CONSTRAINT uq_seasons_nombre UNIQUE (nombre);
  END IF;
EXCEPTION WHEN unique_violation THEN
  RAISE NOTICE 'Hay temporadas con nombre repetido: no se creó uq_seasons_nombre';
END $$;

------------------------------------------------------------------
-- 5. Abogados: correo único
------------------------------------------------------------------
UPDATE lawyers SET correo = LOWER(TRIM(correo));
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'uq_lawyers_correo') THEN
    ALTER TABLE lawyers ADD CONSTRAINT uq_lawyers_correo UNIQUE (correo);
  END IF;
EXCEPTION WHEN unique_violation THEN
  RAISE NOTICE 'Hay abogados con correo repetido: no se creó uq_lawyers_correo';
END $$;

------------------------------------------------------------------
-- 6. Una sola fila en rules_meta
------------------------------------------------------------------
INSERT INTO rules_meta (version)
SELECT 1 WHERE NOT EXISTS (SELECT 1 FROM rules_meta);

------------------------------------------------------------------
-- 7. Índices para las consultas del dashboard
------------------------------------------------------------------
CREATE INDEX IF NOT EXISTS ix_assessments_activity ON assessments (activity_id);
CREATE INDEX IF NOT EXISTS ix_assessments_season   ON assessments (season_id);
CREATE INDEX IF NOT EXISTS ix_assessments_user     ON assessments (user_id);
CREATE INDEX IF NOT EXISTS ix_assessments_estado   ON assessments (estado);
CREATE INDEX IF NOT EXISTS ix_incidents_activity   ON incidents (activity_id);
CREATE INDEX IF NOT EXISTS ix_incidents_lawyer     ON incidents (lawyer_id);
CREATE INDEX IF NOT EXISTS ix_incidents_fecha      ON incidents (fecha);
CREATE INDEX IF NOT EXISTS ix_activities_area      ON processing_activities (area_id);
CREATE INDEX IF NOT EXISTS ix_users_area           ON users (area_id);

------------------------------------------------------------------
-- 7b. Vista para comparar temporadas con las reglas vigentes
-- Cada declaración guarda su puntaje con la versión de reglas de ese momento.
-- Si después cambian las tarifas, los puntajes viejos ya no son comparables.
-- Esta vista recalcula el puntaje con las tarifas ACTUALES usando los mismos
-- datos declarados (categoría, recargos y medidas), sin tocar el histórico.
------------------------------------------------------------------
DROP VIEW IF EXISTS v_declaraciones_vigentes;
CREATE VIEW v_declaraciones_vigentes AS
WITH r AS (
  SELECT
    MAX(valor) FILTER (WHERE tipo_regla = 'RECARGO'   AND clave = 'datos_sensibles')             AS rec_sensibles,
    MAX(valor) FILTER (WHERE tipo_regla = 'RECARGO'   AND clave = 'transferencia_internacional') AS rec_transferencia,
    MAX(valor) FILTER (WHERE tipo_regla = 'DESCUENTO' AND clave = 'cifrado')                     AS des_cifrado,
    MAX(valor) FILTER (WHERE tipo_regla = 'DESCUENTO' AND clave = 'control_acceso')              AS des_acceso,
    MAX(valor) FILTER (WHERE tipo_regla = 'DESCUENTO' AND clave = 'contrato_encargado')          AS des_contrato,
    MAX(valor) FILTER (WHERE tipo_regla = 'UMBRAL'    AND clave = 'bajo_max')                    AS bajo_max,
    MAX(valor) FILTER (WHERE tipo_regla = 'UMBRAL'    AND clave = 'medio_max')                   AS medio_max
  FROM risk_rates
)
SELECT d.id, d.activity_id, d.user_id, d.season_id, d.fecha, d.volumen_titulares, d.estado,
       d.puntaje AS puntaje_declarado, d.nivel AS nivel_declarado, d.version_reglas,
       pa.area_id, pa.categoria_datos,
       c.puntaje,
       CASE WHEN c.puntaje <= r.bajo_max THEN 'Bajo'
            WHEN c.puntaje <= r.medio_max THEN 'Medio'
            ELSE 'Alto' END AS nivel
FROM assessments d
JOIN processing_activities pa ON pa.id = d.activity_id
CROSS JOIN r
CROSS JOIN LATERAL (
  SELECT GREATEST(0, LEAST(100,
      COALESCE((SELECT rr.valor FROM risk_rates rr WHERE rr.tipo_regla = 'BASE' AND rr.clave = pa.categoria_datos), 0)
    + CASE WHEN d.datos_sensibles             THEN COALESCE(r.rec_sensibles, 0)     ELSE 0 END
    + CASE WHEN d.transferencia_internacional THEN COALESCE(r.rec_transferencia, 0) ELSE 0 END
    - CASE WHEN d.med_cifrado                 THEN COALESCE(r.des_cifrado, 0)       ELSE 0 END
    - CASE WHEN d.med_control_acceso          THEN COALESCE(r.des_acceso, 0)        ELSE 0 END
    - CASE WHEN d.med_contrato_encargado      THEN COALESCE(r.des_contrato, 0)      ELSE 0 END
  )) AS puntaje
) c;

------------------------------------------------------------------
-- 8. Datos de demostración (solo agrega lo que falta)
------------------------------------------------------------------

-- Áreas
INSERT INTO areas (nombre) VALUES
  ('Tecnología'), ('Legal'), ('Recursos Humanos'), ('Finanzas'), ('Atención al Cliente')
ON CONFLICT (nombre) DO NOTHING;

-- Responsables de área (misma contraseña que el administrador)
INSERT INTO users (role_id, nombre, correo, password_hash, area_id, cedula, activo)
SELECT (SELECT id FROM roles WHERE nombre = 'Responsable de área'),
       v.nombre, v.correo,
       (SELECT password_hash FROM users WHERE correo = 'admin@habeas.com'),
       (SELECT id FROM areas WHERE nombre = v.area), v.cedula, TRUE
FROM (VALUES
  ('Daniela Rivas',   'drivas@habeas.com',   'Recursos Humanos',    '1710034065'),
  ('Martín Salazar',  'msalazar@habeas.com', 'Finanzas',            '0912345675'),
  ('Paola Herrera',   'pherrera@habeas.com', 'Tecnología',          '1104680135'),
  ('Jorge Villacís',  'jvillacis@habeas.com','Atención al Cliente', '0102030400'),
  ('Sofía Cevallos',  'scevallos@habeas.com','Legal',               '1803456787')
) AS v(nombre, correo, area, cedula)
WHERE NOT EXISTS (SELECT 1 FROM users u WHERE LOWER(u.correo) = v.correo)
  AND NOT EXISTS (SELECT 1 FROM users u WHERE u.cedula = v.cedula);

-- Trámites de otras áreas
INSERT INTO processing_activities (nombre, descripcion, categoria_datos, activa, area_id, responsable_id)
SELECT v.nombre, v.descripcion, v.categoria, TRUE,
       (SELECT id FROM areas WHERE nombre = v.area),
       (SELECT u.id FROM users u WHERE u.correo = v.responsable)
FROM (VALUES
  ('Gestión de cobranzas',         'Contacto y seguimiento de clientes en mora',  'financieros',    'Finanzas',            'msalazar@habeas.com'),
  ('Videovigilancia de oficinas',  'Grabación de cámaras en accesos',             'identificacion', 'Tecnología',          'pherrera@habeas.com'),
  ('Atención de reclamos',         'Registro de quejas de clientes',              'contacto',       'Atención al Cliente', 'jvillacis@habeas.com'),
  ('Contratos con proveedores',    'Datos de representantes legales',            'identificacion', 'Legal',               'scevallos@habeas.com')
) AS v(nombre, descripcion, categoria, area, responsable)
ON CONFLICT (nombre) DO NOTHING;

-- Trámites sin área o sin responsable: se asignan a un responsable válido
UPDATE processing_activities t
SET area_id = COALESCE(t.area_id, (SELECT id FROM areas WHERE nombre = 'Recursos Humanos'))
WHERE t.area_id IS NULL;

UPDATE processing_activities t
SET responsable_id = (
  SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
  WHERE r.nombre = 'Responsable de área' AND u.area_id = t.area_id AND u.activo
  ORDER BY u.id LIMIT 1)
WHERE t.responsable_id IS NULL
   OR NOT EXISTS (SELECT 1 FROM users u WHERE u.id = t.responsable_id AND u.area_id = t.area_id);

-- Especialidades
INSERT INTO specialties (nombre) VALUES
  ('Protección de datos personales'), ('Derecho electoral'), ('Derecho inmobiliario y vivienda'),
  ('Derecho administrativo'), ('Derecho laboral'), ('Delitos informáticos'), ('Derecho tributario')
ON CONFLICT (nombre) DO NOTHING;

-- Temporadas de 2024 para tener al menos tres puntos en la proyección histórica
INSERT INTO seasons (nombre, tipo, fecha_inicio, fecha_fin)
SELECT v.nombre, v.tipo, v.ini::date, v.fin::date
FROM (VALUES
  ('Elecciones 2024',            'ELECTORAL',  '2024-01-08', '2024-03-31'),
  ('Campaña de vivienda 2024',   'VIVIENDA',   '2024-04-01', '2024-06-30'),
  ('Declaración de renta 2024',  'TRIBUTARIA', '2024-07-01', '2024-09-30')
) AS v(nombre, tipo, ini, fin)
WHERE NOT EXISTS (SELECT 1 FROM seasons s WHERE LOWER(s.nombre) = LOWER(v.nombre))
  AND NOT EXISTS (SELECT 1 FROM seasons s WHERE s.tipo = v.tipo
                  AND s.fecha_inicio <= v.fin::date AND s.fecha_fin >= v.ini::date);

-- Temporadas sin trámites: se enlazan según la categoría de datos
INSERT INTO season_activities (season_id, activity_id)
SELECT s.id, t.id
FROM seasons s
JOIN processing_activities t ON t.activa AND (
     (s.tipo = 'ELECTORAL'  AND t.categoria_datos IN ('identificacion', 'contacto'))
  OR (s.tipo = 'VIVIENDA'   AND t.categoria_datos IN ('financieros', 'identificacion'))
  OR (s.tipo = 'TRIBUTARIA' AND t.categoria_datos IN ('financieros', 'laborales'))
  OR (s.tipo NOT IN ('ELECTORAL', 'VIVIENDA', 'TRIBUTARIA')))
WHERE NOT EXISTS (SELECT 1 FROM season_activities x WHERE x.season_id = s.id)
ON CONFLICT DO NOTHING;

-- Especialidades que requiere cada trámite (solo a los que no tienen)
INSERT INTO activity_specialties (activity_id, specialty_id)
SELECT t.id, sp.id
FROM processing_activities t
JOIN specialties sp ON
     sp.nombre = 'Protección de datos personales'
  OR (sp.nombre = 'Derecho laboral'                 AND t.categoria_datos = 'laborales')
  OR (sp.nombre = 'Derecho administrativo'          AND t.categoria_datos = 'financieros')
  OR (sp.nombre = 'Delitos informáticos'            AND t.categoria_datos = 'identificacion')
  OR (sp.nombre = 'Derecho electoral'               AND EXISTS (
        SELECT 1 FROM season_activities sa JOIN seasons s ON s.id = sa.season_id
        WHERE sa.activity_id = t.id AND s.tipo = 'ELECTORAL'))
  OR (sp.nombre = 'Derecho inmobiliario y vivienda' AND EXISTS (
        SELECT 1 FROM season_activities sa JOIN seasons s ON s.id = sa.season_id
        WHERE sa.activity_id = t.id AND s.tipo = 'VIVIENDA'))
WHERE NOT EXISTS (SELECT 1 FROM activity_specialties x WHERE x.activity_id = t.id)
ON CONFLICT DO NOTHING;

-- Abogados de demostración y sus especialidades
INSERT INTO lawyers (nombre, correo, telefono, matricula)
SELECT v.* FROM (VALUES
  ('Gabriela Montalvo', 'gmontalvo@estudio.ec', '0994561237', '17-2016-417'),
  ('Ricardo Espinoza',  'respinoza@estudio.ec', '0981122334', '09-2011-209')
) AS v(nombre, correo, telefono, matricula)
WHERE NOT EXISTS (SELECT 1 FROM lawyers l WHERE l.matricula = v.matricula OR l.correo = v.correo);

INSERT INTO lawyer_specialties (lawyer_id, specialty_id)
SELECT l.id, sp.id
FROM lawyers l
JOIN specialties sp ON sp.nombre = 'Protección de datos personales'
   OR sp.id = (SELECT id FROM specialties ORDER BY id OFFSET (l.id % 6) LIMIT 1)
   OR sp.id = (SELECT id FROM specialties ORDER BY id OFFSET ((l.id + 3) % 6) LIMIT 1)
WHERE NOT EXISTS (SELECT 1 FROM lawyer_specialties x WHERE x.lawyer_id = l.id)
ON CONFLICT DO NOTHING;

-- Declaraciones históricas: una por responsable del área, por trámite y temporada,
-- solo donde todavía no hay ninguna. El puntaje se calcula con las tarifas vigentes.
WITH t AS (SELECT tipo_regla, clave, valor FROM risk_rates),
version AS (SELECT MAX(version) AS v FROM