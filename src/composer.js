/**
 * Compositor de texto MdC dentro del bloque (ventana modal).
 *
 * Paleta de signos de la lista de Gardiner (catálogo inyectado por PHP en
 * window.ftHieroSigns), búsqueda por código o transliteración, botones de
 * operadores MdC y ejemplos listos para insertar. Inserta en la posición del
 * cursor del campo MdC del bloque.
 */
import { __ } from '@wordpress/i18n';
import { useMemo, useState } from '@wordpress/element';
import {
	Button,
	Modal,
	SearchControl,
	SelectControl,
} from '@wordpress/components';

/**
 * Operadores MdC: etiqueta visible y texto insertado.
 */
const OPERATORS = [
	{ label: '-', text: '-', title: __( 'Juxtaposes signs', 'egyptian-hieroglyphs-mdc' ) },
	{ label: ':', text: ':', title: __( 'Vertical quadrat (stacks signs)', 'egyptian-hieroglyphs-mdc' ) },
	{ label: '*', text: '*', title: __( 'Horizontal group', 'egyptian-hieroglyphs-mdc' ) },
	{ label: '<- ->', text: '<-  ->', caret: 3, title: __( 'Insert an empty cartouche', 'egyptian-hieroglyphs-mdc' ) },
	{ label: '␣', text: ' ', title: __( 'Separates words', 'egyptian-hieroglyphs-mdc' ) },
	{ label: '↵', text: '\n', title: __( 'New line (fragment)', 'egyptian-hieroglyphs-mdc' ) },
];

/**
 * Ejemplos para quien no conoce la notación.
 */
export const EXAMPLES = [
	{ label: __( 'God (nTr)', 'egyptian-hieroglyphs-mdc' ), mdc: 'nTr' },
	{ label: __( 'Life (anx)', 'egyptian-hieroglyphs-mdc' ), mdc: 'anx' },
	{ label: __( 'Life, prosperity, health', 'egyptian-hieroglyphs-mdc' ), mdc: 'anx-U28-S29' },
	{ label: __( 'Cartouche of Thutmose III', 'egyptian-hieroglyphs-mdc' ), mdc: '<- mn-xpr-ra ->' },
	{ label: __( 'Ramesses', 'egyptian-hieroglyphs-mdc' ), mdc: '<- ra-ms-s-sw ->' },
	{ label: __( 'Offering formula (Htp-di-nsw)', 'egyptian-hieroglyphs-mdc' ), mdc: 'sw-t:n-Htp:t*p-di' },
];

function signs() {
	return Array.isArray( window.ftHieroSigns ) ? window.ftHieroSigns : [];
}

function categories() {
	const cats = ( window.ftHieroI18n && window.ftHieroI18n.cats ) || {};
	const present = new Set( signs().map( ( s ) => s.g ) );
	return Object.keys( cats )
		.filter( ( k ) => present.has( k ) )
		.map( ( k ) => ( { value: k, label: `${ k } · ${ cats[ k ] }` } ) );
}

export default function Composer( { onInsert, onClose } ) {
	const cats = useMemo( categories, [] );
	const [ cat, setCat ] = useState( cats.length ? cats[ 0 ].value : 'A' );
	const [ query, setQuery ] = useState( '' );

	const list = useMemo( () => {
		const q = query.trim().toLowerCase();
		if ( q ) {
			return signs()
				.filter(
					( s ) =>
						s.c.toLowerCase().indexOf( q ) === 0 ||
						( s.t && s.t.toLowerCase().indexOf( q ) === 0 )
				)
				.slice( 0, 80 );
		}
		return signs().filter( ( s ) => s.g === cat );
	}, [ cat, query ] );

	return (
		<Modal
			title={ __( 'MdC text composer', 'egyptian-hieroglyphs-mdc' ) }
			onRequestClose={ onClose }
			className="ft-hiero-composer-modal"
			size="large"
		>
			<p className="ft-hiero-composer-help">
				{ __(
					'Click a sign or operator to insert it at the cursor position. You can keep typing in the block while this window is open.',
					'egyptian-hieroglyphs-mdc'
				) }
			</p>

			<div className="ft-hiero-composer-ops">
				{ OPERATORS.map( ( op ) => (
					<Button
						key={ op.label }
						variant="secondary"
						size="small"
						label={ op.title }
						showTooltip
						onClick={ () => onInsert( op.text, op.caret ) }
					>
						{ op.label }
					</Button>
				) ) }
			</div>

			<div className="ft-hiero-composer-filters">
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Category', 'egyptian-hieroglyphs-mdc' ) }
					value={ cat }
					options={ cats }
					onChange={ ( v ) => {
						setCat( v );
						setQuery( '' );
					} }
				/>
				<SearchControl
					__nextHasNoMarginBottom
					label={ __( 'Search code or transliteration…', 'egyptian-hieroglyphs-mdc' ) }
					placeholder={ __( 'Search code or transliteration…', 'egyptian-hieroglyphs-mdc' ) }
					value={ query }
					onChange={ setQuery }
				/>
			</div>

			<div className="ft-hiero-composer-grid" role="list">
				{ list.length === 0 && (
					<p>{ __( 'No signs in this category.', 'egyptian-hieroglyphs-mdc' ) }</p>
				) }
				{ list.map( ( s ) => (
					<Button
						key={ s.c }
						role="listitem"
						className="ft-hiero-composer-sign"
						label={ s.c + ( s.t ? ' · ' + s.t : '' ) }
						showTooltip
						onClick={ () => onInsert( s.c, null, true ) }
					>
						<span className="glyph" aria-hidden="true">{ s.u }</span>
						<span className="code">{ s.c }</span>
					</Button>
				) ) }
			</div>
		</Modal>
	);
}
