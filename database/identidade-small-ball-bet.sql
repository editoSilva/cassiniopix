-- Identidade visual Small Ball Bet para bancos JA existentes.
-- Instalacao nova nao precisa: o cassinopix.sql ja vem com estes valores.
SET NAMES utf8mb4;
UPDATE custom_layouts SET primary_color='#ED2528', primary_opacity_color='#ED252822', secundary_color='#C62124', cc_topo_botao='#ED2528', barra_logo='#141416', icone_presente='#ED2528', menu_lateral='#101012', cor_fundo='#0B0B0C', fundo_icone='#2A1214' WHERE id=1;
UPDATE settings SET software_name='Small Ball Bet', software_description='Slots, Cassino ao Vivo e Esportes', software_favicon='uploads/smallballbet-favicon.png', software_logo_white='uploads/smallballbet-logo-white.png', software_logo_black='uploads/smallballbet-logo-black.png' WHERE id=1;
UPDATE banners SET image='sbb-top1.png' WHERE id=8 AND image='01JNANKYEEM27MVWCWHK9Q5HVV.png';
UPDATE banners SET image='sbb-top2.png' WHERE id=9 AND image='01JNANN7EP0NNSGVNQN6FYG2WE.png';
UPDATE banners SET image='sbb-top3.png' WHERE id=10 AND image='01JNANRAZSYV83YD5WF53GRAQ5.png';
UPDATE banners SET image='sbb-banner-1.jpg' WHERE id=12 AND image='01JQKP1FHNGST2PT35VQ1RVKYV.png';
UPDATE banners SET image='sbb-banner-2.jpg' WHERE id=16 AND image='01JNAP0R343RKW3A0EEMCCEQN1.jpg';
UPDATE banners SET image='sbb-banner-3.jpg' WHERE id=17 AND image='01JNAP18JB8Q78JB9NN7KYKCA6.jpg';
UPDATE banners SET image='sbb-banner-4.jpg' WHERE id=18 AND image='01JNAP1QXK77NK48ZMVFDZ2EVX.jpg';
UPDATE banners SET image='sbb-banner-5.jpg' WHERE id=19 AND image='01JNAP24CQ6YEY225XAEF71M1J.jpg';
UPDATE games SET cover='sbb-game-fortune-tiger.jpg' WHERE cover='01JNAPDV1KZW40T2MADY9M0RCH.jpg';
UPDATE games SET cover='sbb-game-fortune-rabbit.png' WHERE cover='01JNAPN2EVHHBM3VNA9XN2SJMX.png';
UPDATE games SET cover='sbb-game-gates-of-olympus.png' WHERE cover='01JNAPEY372WP7ET19GK4G5T1G.png';
UPDATE games SET cover='sbb-game-fortune-snake.jpg' WHERE cover='01JNAPMFHQCGQ6DSJM9R4HJQ79.jpg';
UPDATE games SET cover='sbb-game-zeus-vs-hades.jpg' WHERE cover='01JNAPHH1ZZ2ST0F4J86WCJC89.jpg';
UPDATE custom_layouts SET linkcassino='smallballbet.com' WHERE id=1;
